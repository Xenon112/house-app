<?php
/**
 * Receipt reader: photo of a shop receipt → list of bought food → stock.
 *
 * The photo is read by Claude (Anthropic API, a small cheap model that can see images) and comes back as a
 * clean list. Nothing is added to the stock until a person has looked at the list and tapped "Add to stock".
 * Plain curl, like the Telegram part: no libraries, nothing to install on the server.
 *
 * Key: config.php 'anthropic_key', or pasted by the admin in Settings (stored in the database).
 */

const HS_RECEIPT_MODEL = 'claude-haiku-5-5';
const HS_RECEIPT_UNITS = ['', 'pcs', 'g', 'kg', 'ml', 'l', 'pack', 'can', 'bottle', 'jar'];
const HS_RECEIPT_DAILY_LIMIT = 20;      // scans per person per day (keeps the API bill safe)

function hs_ai_key(): string {
    $k = trim((string)(hs_config()['anthropic_key'] ?? ''));
    return $k !== '' && !str_starts_with($k, 'CHANGE-ME') ? $k : trim((string)hs_setting('ai_key', ''));
}

function hs_receipt_ready(): bool {
    return hs_ai_key() !== '' || !empty(hs_config()['receipt_mock']);
}

/** Admin saves the key after a tiny test call. */
function hs_ai_save_key(string $key): array {
    $key = trim($key);
    if (!preg_match('/^sk-ant-[A-Za-z0-9_-]{20,}$/', $key)) return ['ok' => false, 'error' => 'That does not look like an Anthropic API key (it starts with sk-ant-).'];
    $r = hs_ai_call($key, ['model' => HS_RECEIPT_MODEL, 'max_tokens' => 16, 'messages' => [['role' => 'user', 'content' => 'Reply with OK.']]]);
    if (!$r['ok']) return $r;
    hs_set_setting('ai_key', $key);
    return ['ok' => true];
}

/** Raw call to the Messages API. Returns ['ok'=>true,'json'=>…] or ['ok'=>false,'error'=>…]. */
function hs_ai_call(string $key, array $body): array {
    if (!function_exists('curl_init')) return ['ok' => false, 'error' => 'PHP curl is missing on this server.'];
    $ch = curl_init('https://api.anthropic.com/v1/messages');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 90, CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['content-type: application/json', 'x-api-key: ' . $key, 'anthropic-version: 2023-06-01'],
        CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ]);
    if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) curl_setopt($ch, CURLOPT_SSL_OPTIONS, CURLSSLOPT_NATIVE_CA);
    $raw = curl_exec($ch);
    $err = curl_error($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if ($raw === false) return ['ok' => false, 'error' => 'The receipt reader could not be reached (' . $err . ').'];
    $j = json_decode((string)$raw, true);
    if ($code === 401 || $code === 403) return ['ok' => false, 'error' => 'The Anthropic key was not accepted. Check it in Settings.'];
    if ($code === 429 || $code === 529 || $code === 503) return ['ok' => false, 'error' => 'The receipt reader is busy right now. Try again in a minute.'];
    if ($code >= 400 || !is_array($j)) {
        $msg = (string)($j['error']['message'] ?? '');
        if (stripos($msg, 'credit balance') !== false) return ['ok' => false, 'error' => 'The Anthropic account has no credit left. Add credit at console.anthropic.com.'];
        return ['ok' => false, 'error' => 'The receipt reader returned an error' . ($msg !== '' ? ': ' . mb_substr($msg, 0, 160) : ' (' . $code . ').')];
    }
    return ['ok' => true, 'json' => $j];
}

/** The JSON shape Claude must answer with. */
function hs_receipt_schema(): array {
    return [
        'type' => 'object',
        'properties' => [
            'store' => ['type' => 'string'],
            'total' => ['type' => 'number'],
            'items' => ['type' => 'array', 'items' => [
                'type' => 'object',
                'properties' => [
                    'name'        => ['type' => 'string'],
                    'raw'         => ['type' => 'string'],
                    'count'       => ['type' => 'number'],
                    'pack_amount' => ['type' => 'number'],
                    'pack_unit'   => ['type' => 'string', 'enum' => ['g', 'kg', 'ml', 'l', 'pcs', '']],
                    'category'    => ['type' => 'string', 'enum' => HS_CATEGORIES],
                    'match'       => ['type' => 'string'],
                ],
                'required' => ['name', 'raw', 'count', 'pack_amount', 'pack_unit', 'category', 'match'],
                'additionalProperties' => false,
            ]],
        ],
        'required' => ['store', 'total', 'items'],
        'additionalProperties' => false,
    ];
}

/** Read one receipt (image or PDF bytes). Returns ['ok'=>true,'store','total','items'=>[…]] or ['ok'=>false,'error']. */
function hs_receipt_read(string $bytes, string $mime): array {
    // Testing hook: a JSON file instead of a real call (only if config.php sets 'receipt_mock')
    if (!empty(hs_config()['receipt_mock']) && is_file((string)hs_config()['receipt_mock'])) {
        $d = json_decode((string)file_get_contents((string)hs_config()['receipt_mock']), true);
        return is_array($d) ? ['ok' => true] + $d : ['ok' => false, 'error' => 'Mock file is not valid JSON.'];
    }
    $key = hs_ai_key();
    if ($key === '') return ['ok' => false, 'error' => 'The receipt reader is not set up yet.'];

    $stock = [];
    foreach (hs_db()->query('SELECT name, unit FROM items ORDER BY name COLLATE NOCASE LIMIT 400') as $r) {
        $stock[] = $r['name'] . ($r['unit'] !== '' ? ' (' . $r['unit'] . ')' : '');
    }
    $isPdf = $mime === 'application/pdf';
    $prompt = "This is a shop receipt (grocery store, supermarket, drugstore or an online-order invoice). List what was bought so the household can add it to its stock.\n\n"
        . "Rules:\n"
        . "- One entry per product. If the same product appears on several lines, add them together in `count`.\n"
        . "- `name`: a short, generic, singular product name a person would use at home, ALWAYS IN ENGLISH. The receipt is usually in German, so translate it (Vollmilch → \"Milk\", Gurke → \"Cucumber\", Hackfleisch → \"Minced meat\", Spülmittel → \"Dish soap\", Eier → \"Eggs\", Passierte Tomaten → \"Tomato sauce\"). Never copy the printed abbreviation or German wording into `name`.\n"
        . "- `raw`: the line exactly as printed on the receipt (it stays in the original language).\n"
        . "- `count`: how many packs/pieces were bought. For items sold by weight (e.g. 0.532 kg bananas) use count 1 and put the weight in pack_amount / pack_unit.\n"
        . "- `pack_amount` and `pack_unit`: the size of ONE pack when printed or obvious (500 g, 1 l, 6 x 0.33 l = amount 1.98 unit l). Use 0 and \"\" when unknown; use \"pcs\" only when the pack holds a number of pieces (e.g. 10 eggs = 10 pcs).\n"
        . "- `category`: where it is kept at home.\n"
        . "- `match`: if the product is the same kind of thing as one of the existing stock items, the exact name of that item (without the unit in brackets); otherwise an empty string. Match by meaning even if the existing name is in another language (stock \"Milch\" and a receipt line \"Vollmilch\" are the same product).\n"
        . "- Leave out: bottle deposits (Pfand), carrier bags, discounts, coupons, taxes, totals, payment lines, gift cards. Keep household goods such as cleaning products and toiletries (category \"Bathroom & cleaning\").\n"
        . "- `store`: the shop name, `total`: the amount paid (0 if not visible).\n\n"
        . "Existing stock items: " . ($stock ? implode('; ', $stock) : '(none yet)');
    $block = $isPdf
        ? ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => base64_encode($bytes)]]
        : ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $mime, 'data' => base64_encode($bytes)]];
    $body = [
        'model' => HS_RECEIPT_MODEL,
        'max_tokens' => 6000,
        'output_config' => ['effort' => 'low', 'format' => ['type' => 'json_schema', 'schema' => hs_receipt_schema()]],
        'messages' => [['role' => 'user', 'content' => [$block, ['type' => 'text', 'text' => $prompt]]]],
    ];
    $r = hs_ai_call($key, $body);
    if (!$r['ok'] && preg_match('/output_config|schema|format|effort/i', $r['error'])) {
        // Safety net: if the API rejects the strict-JSON option, ask for plain JSON in the prompt instead
        unset($body['output_config']);
        $body['messages'][0]['content'][1]['text'] .= "

Answer with JSON only, no other text: {\"store\": string, \"total\": number, \"items\": [{\"name\", \"raw\", \"count\", \"pack_amount\", \"pack_unit\", \"category\", \"match\"}]}";
        $r = hs_ai_call($key, $body);
    }
    if (!$r['ok']) return $r;
    $j = $r['json'];
    $stop = (string)($j['stop_reason'] ?? '');
    if ($stop === 'refusal') return ['ok' => false, 'error' => 'The receipt reader could not read this picture. Try a clearer photo.'];
    if ($stop === 'max_tokens') return ['ok' => false, 'error' => 'This receipt is very long. Photograph it in two parts.'];
    $text = '';
    foreach ((array)($j['content'] ?? []) as $b) if (($b['type'] ?? '') === 'text') $text .= $b['text'];
    $d = json_decode($text, true);
    if (!is_array($d) && preg_match('/\{.*\}/s', $text, $m)) $d = json_decode($m[0], true);   // tolerate a code fence around the JSON
    if (!is_array($d) || !isset($d['items']) || !is_array($d['items'])) return ['ok' => false, 'error' => 'Could not make sense of the answer. Try the photo again.'];
    return ['ok' => true] + $d;
}

function hs_receipt_norm(string $s): string {
    $s = mb_strtolower(trim($s));
    $s = preg_replace('/[^\p{L}\p{N} ]+/u', '', $s);
    return trim((string)preg_replace('/\s+/', ' ', $s));
}

/** Which stock item is this product? The exact name Claude gave, else a unique near match. */
function hs_receipt_find(string $name, string $match, array $items): int {
    $by = [];
    foreach ($items as $i) $by[hs_receipt_norm($i['name'])] = (int)$i['id'];
    foreach ([$match, $name] as $cand) {
        $n = hs_receipt_norm($cand);
        if ($n !== '' && isset($by[$n])) return $by[$n];
    }
    $n = hs_receipt_norm($name);
    if (mb_strlen($n) >= 4) {
        $hits = [];
        foreach ($by as $k => $id) {
            if (mb_strlen($k) >= 4 && (str_contains($k, $n) || str_contains($n, $k))) $hits[$id] = true;
        }
        if (count($hits) === 1) return (int)array_key_first($hits);
    }
    return 0;
}

/** Turn Claude's list into review rows: what to add, in which unit, to which stock item (0 = new food). */
function hs_receipt_rows(array $data): array {
    $items = hs_db()->query('SELECT * FROM items')->fetchAll();
    $byId = [];
    foreach ($items as $i) $byId[(int)$i['id']] = $i;
    $rows = [];
    foreach ((array)($data['items'] ?? []) as $it) {
        $name = trim((string)($it['name'] ?? ''));
        if ($name === '') continue;
        $count = max(0.0, (float)($it['count'] ?? 1)) ?: 1.0;
        $pa = max(0.0, (float)($it['pack_amount'] ?? 0));
        $pu = in_array($it['pack_unit'] ?? '', ['g', 'kg', 'ml', 'l', 'pcs'], true) ? (string)$it['pack_unit'] : '';
        $cat = in_array($it['category'] ?? '', HS_CATEGORIES, true) ? (string)$it['category'] : 'Pantry';
        $id = hs_receipt_find($name, (string)($it['match'] ?? ''), $items);
        $qty = $count; $unit = ''; $check = false;
        if ($id) {
            $unit = (string)$byId[$id]['unit'];
            $family = fn(string $u) => ['g' => 'w', 'kg' => 'w', 'ml' => 'v', 'l' => 'v'][mb_strtolower($u)] ?? '';
            if ($pu === 'pcs' && $pa > 0 && $family($unit) === '') $qty = $count * $pa;       // a pack of 10 eggs
            if ($family($unit) !== '') {
                if ($pa > 0 && $family($pu) === $family($unit)) $qty = round(hs_convert($count * $pa, $pu, $unit), 2);
                else $check = true;     // the stock is in grams / ml but the receipt shows no size
            }
        } elseif ($pa > 0 && $pu === 'pcs') {
            $qty = $count * $pa; $unit = 'pcs';
        } elseif ($pa > 0 && in_array($pu, ['g', 'kg', 'ml', 'l'], true)) {
            $amount = $count * $pa;
            if ($pu === 'kg') { $amount *= 1000; $pu = 'g'; }
            $qty = round($amount, 2); $unit = $pu;
        }
        $rows[] = ['name' => $name, 'raw' => (string)($it['raw'] ?? ''), 'qty' => $qty, 'unit' => $unit, 'cat' => $cat, 'item' => $id, 'check' => $check];
    }
    return $rows;
}

/**
 * Put the confirmed rows into the stock. Existing food gets more, new food is created.
 * Returns ['added' => n, 'new' => n, 'names' => [...]].
 */
function hs_receipt_apply(array $rows): array {
    $db = hs_db();
    $added = 0; $new = 0; $names = [];
    foreach ($rows as $r) {
        if (empty($r['on'])) continue;
        $name = mb_substr(trim((string)($r['name'] ?? '')), 0, 80);
        $qty = max(0.0, (float)str_replace(',', '.', (string)($r['qty'] ?? '0')));
        $unit = mb_substr(trim((string)($r['unit'] ?? '')), 0, 20);
        if ($name === '' || $qty <= 0) continue;
        $id = (int)($r['item'] ?? 0);
        $item = $id ? hs_item($id) : null;
        if (!$item) $item = ($fid = hs_find_item_by_name($name)) ? hs_item($fid) : null;   // two lines of the same new food
        if ($item) {
            hs_item_set_qty((int)$item['id'], (float)$item['qty'] + hs_convert($qty, $unit, (string)$item['unit']));
            $names[] = $item['name'];
        } else {
            $cat = in_array($r['cat'] ?? '', HS_CATEGORIES, true) ? (string)$r['cat'] : 'Pantry';
            $min = in_array(mb_strtolower($unit), ['g', 'ml'], true) ? 100 : 1;
            $db->prepare('INSERT INTO items (name, category, unit, qty, min_qty, target_qty, low_alerted) VALUES (?,?,?,?,?,?,0)')
               ->execute([$name, $cat, $unit, $qty, $min, max($qty, $min + 1)]);
            $nid = (int)$db->lastInsertId();
            $db->prepare('UPDATE recipe_ingredients SET item_id = ? WHERE item_id IS NULL AND name = ? COLLATE NOCASE')->execute([$nid, $name]);
            $new++;
            $names[] = $name;
        }
        $added++;
    }
    return ['added' => $added, 'new' => $new, 'names' => $names];
}

/** Scans left today for this person. */
function hs_receipt_quota(int $uid): int {
    $k = 'scans_' . date('Ymd');
    return max(0, HS_RECEIPT_DAILY_LIMIT - (int)hs_user_setting($uid, $k, '0'));
}
function hs_receipt_count(int $uid): void {
    $k = 'scans_' . date('Ymd');
    hs_set_user_setting($uid, $k, (string)((int)hs_user_setting($uid, $k, '0') + 1));
    hs_db()->exec("DELETE FROM user_settings WHERE k LIKE 'scans\\_%' ESCAPE '\\' AND k < 'scans_" . date('Ymd', strtotime('-3 days')) . "'");
}

/** File type from the first bytes (no PHP extension needed). '' if it is not a supported picture or PDF. */
function hs_sniff_mime(string $b): string {
    if (str_starts_with($b, "\xFF\xD8\xFF")) return 'image/jpeg';
    if (str_starts_with($b, "\x89PNG\r\n\x1A\n")) return 'image/png';
    if (str_starts_with($b, 'GIF8')) return 'image/gif';
    if (str_starts_with($b, 'RIFF') && substr($b, 8, 4) === 'WEBP') return 'image/webp';
    if (str_starts_with($b, '%PDF')) return 'application/pdf';
    return '';
}