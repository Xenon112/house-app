# Our House — chores, food and recipes

A small website for the whole household, built to be used on a touch-screen tablet (and phones).
Same look as the Refurbisch dashboard: warm brown → orange, Inter font, light + dark mode.

- **Today** — a podium of who did the most chores and to-dos this month (with the prize you set), the three areas,
  what is for you today and the shopping list.
- **Three areas: Home · Cooking · Car** — each has its own chores. Tick them with one tap, repeat them (daily, weekly,
  every N days or months), give them to a person or let people **take turns**. Anyone can tap **"I'll do it"**, or tick
  someone else's chore — the person who ticks gets the credit. One tap adds the *usual* chores (vacuum, tyre pressure,
  TÜV, oil change…).
  **Home is split into Kitchen · 1st Floor · 2nd Floor** (and Other), each with its rooms (Xheni's room, Bathroom, Living room /
  Yara's room, Bathroom, Bedroom). A list of usual chores per room is waiting; you tick the ones you want, and chores in a
  person's own room go to that person (matched by first name).
- **Whole-house chores** — "Vacuum the whole house", "Mop the whole house", dust, bins, bed sheets, tidy up, windows. Ticking one also ticks
  the same job in every room (vacuum the room, vacuum the floor…) and counts as one point on the podium. Undo brings all of them back.
- **Car reminders with dates** — TÜV/HU (reminder 4 weeks before it runs out, every 2 years), car tax, insurance (compare and
  cancel by 30 Nov) and tyres by the German rule "O bis O": winter tyres reminder on 1 October, summer tyres 2 weeks before
  Easter (worked out for every year).
- **Urgent button** on every chore and to-do, next to "I'll do it": one tap moves it to the top and tells the person.
- **To-do list** (Home and Car) — one-off jobs like "fix the shelf", "paint the wall", "tidy the cellar". Quick add,
  urgent flag, place, due date, who does it. Done to-dos count for the podium too.
- **Cooking** — *Stock* with your **main foods (★) on top** and big − / + buttons, the *Shopping* list, *Recipes*
  and the kitchen chores. Recipes are linked to the stock and show **Ready to cook** or **Missing …**; "I cooked this" takes
  the ingredients out (kg ↔ g and l ↔ ml are converted).
- **Receipt reader** — photo of a shop receipt (or a PDF invoice) → the groceries are read, matched to your stock,
  you check the list, tap *Add to stock*. Needs an Anthropic key (see below).
- **Scores** — month by month, hall of fame. On the 1st the winner of last month gets the 🏆 and the prize,
  everyone gets the summary.
- **Alerts on phone and Telegram** — chore or to-do given to you, daily reminder, who did what, new to-dos, food running low,
  new recipes, monthly champion. Everyone chooses which ones they want.

## Receipt reader (optional)
The admin opens **Settings → Receipt reader** and pastes an Anthropic API key (console.anthropic.com → API keys; add a few
euros of credit). A scan costs about a cent. The photo is sent to Anthropic only when someone scans; every person can scan
up to 20 receipts a day. Nothing is added until a person has checked the list.
(Or put `'anthropic_key' => 'sk-ant-…'` in `config.php`.)

## Monthly prize
**Settings → Monthly prize** (admin): type what the winner gets, or tap an idea. It shows on the podium and in the
winner alert.

## Telegram (optional)
1. Admin: in Telegram open **@BotFather**, send `/newbot`, pick a name → copy the token →
   app **Settings → Telegram** → paste → *Connect bot*. (One bot for the whole house.)
2. Each person: **Settings → Telegram → "1. Open Telegram and press Start"**, then **"2. Done — connect me"**.
   Their alerts now also arrive in Telegram (same on/off choices as phone alerts).
   No webhook is used, so don't connect this bot to anything else.

## Requirements
PHP 8.1+ with `pdo_sqlite`, `openssl`, `curl` (all standard on Plesk). No database server, no extra libraries.
**HTTPS is required** for phone alerts (Plesk → SSL/TLS → Let's Encrypt).

## Install on Plesk
1. Create a subdomain, e.g. `house.refurbisch.de` (or any domain), with PHP 8.x and Let's Encrypt.
2. Get the files into its `httpdocs`, either:
   - **Plesk Git (recommended, same as the website):** Websites & Domains → the subdomain → Git →
     remote repository `https://github.com/Xenon112/house-app.git`, branch `main`, deploy to `httpdocs`.
     The repo is public, so no deploy key is needed. Turn on automatic deployment so every push to `main` updates the site.
   - or upload the files by hand.
   `config.php` and `data/` are not in git — they live only on the server, so deploys never overwrite them.
3. Copy `config.sample.php` to `config.php` and change:
   - `setup_key` and `cron_key` → long random text (e.g. from a password generator)
   - `contact_email` → your address (only sent to the push services)
   - optional: `data_dir` → a folder outside `httpdocs`, e.g. `/var/www/vhosts/refurbisch.de/house-data`
4. Open the site → you land on **Set up**: enter the setup key and create your (admin) account.
5. Settings → Household → **Manage people**: add everyone with a username + password.
6. Plesk → **Scheduled Tasks** → Add task → *Fetch a URL* →
   `https://house.example.com/cron.php?key=YOUR_CRON_KEY`, every 15 minutes.
   (Without it, reminders still go out whenever someone opens the app — the task just makes them on time.)

## Phone alerts on each device
- **Android / computer:** log in → Settings → *Turn on alerts on this device* → Allow.
- **iPhone / iPad (iOS 16.4+):** open the site in Safari → Share → *Add to Home Screen* →
  open it from the home screen → log in → Settings → *Turn on alerts on this device*.
- The kitchen tablet: log in once with "Keep me signed in" (stays logged in for 90 days).

## Files
| File | What it is |
|---|---|
| `index.php` | Today: podium, areas, my jobs, shopping list |
| `chores.php`, `chore_edit.php` | Chores of an area (`?c=home|cooking|car`) and add/edit |
| `todos.php`, `todo_edit.php` | One-off to-do list |
| `receipt.php` | Receipt reader |
| `scores.php` | Monthly scores and hall of fame |
| `food.php`, `item_edit.php` | Stock, shopping list, add/edit food |
| `recipes.php`, `recipe.php`, `recipe_edit.php` | Recipes |
| `alerts.php`, `settings.php`, `members.php` | Alerts list, settings, household |
| `api.php` | Tick / +− actions (JSON) |
| `push.php`, `sw.js` | Phone alerts (web push, VAPID — same method as the Refurbisch dashboard) |
| `cron.php` | Reminder job |
| `includes/` | Logic (database, login, chores, food, alerts, layout) |
| `data/` | The SQLite database (secret file name, blocked by `.htaccess`) |

## Backup
Download the `.sqlite` file in `data/` (or your `data_dir`). That's all the data.
