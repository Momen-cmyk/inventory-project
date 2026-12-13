# Prompt: Build my event-items inventory app (PHP + MySQL)

Paste everything below into an AI coding tool (for example Claude Code). It describes every detail of the app. Ask the tool to test each feature before it says it is finished.

---

## 1. What this app is for

I own items for events: acrylic signs, display stands, boxes, pearls, spoons, tools and similar supplies. I want one clear place to see what I own, how many I have, what is running low, and where I got each item. I do not sell items online and I do not need prices, invoices or customers.

I add items mostly from my phone, often while reading a WhatsApp chat with photos and a caption like "3 small Luxe sign". Names are often in Arabic, so right-to-left text must work automatically. The app is used by one person (me), protected by a password.

## 2. Tech and files

- PHP 8 and MySQL 5.7+ or MariaDB 10.3+, using PDO with prepared statements only.
- Plain HTML, CSS and vanilla JavaScript. No framework, no npm, no build step. It must run on XAMPP (Windows or Mac) and on ordinary cPanel shared hosting.
- Files in one folder:
  - `index.html` (all pages of the app, CSS and JS inside it)
  - `api.php` (all server code)
  - `config.php` (DB_HOST, DB_NAME, DB_USER, DB_PASS, APP_PASSWORD)
  - `schema.sql` (creates all tables)
  - `.htaccess` (disable directory listing, deny access to schema.sql)
  - `README.md` (setup and backup steps)
- Comment the code in simple English. I am not a developer.
- It must also run on **free hosting such as InfinityFree**: PHP 8.3, no Node.js, no cron jobs, no email sending, 5 GB disk, a limit of about 50,000 page hits per day, and the database host is NOT `localhost` (it is a name like `sqlXXX.infinityfree.com` shown in the host's panel, so `DB_HOST` in `config.php` must be easy to change). Use only PDO MySQL, JSON and mbstring. No Composer, no extra libraries.
- Only external resources allowed: Google Fonts (Bricolage Grotesque and DM Sans). Always give system-font fallbacks.
- Never use `alert()`, `confirm()` or `prompt()`. Build confirmations into the page.

## 3. Database (all tables utf8mb4, InnoDB)

**categories**: `id` INT auto, `name` VARCHAR(100) unique, `color` CHAR(7) like `#2f6f5e`.

**tags**: `id` INT auto, `name` VARCHAR(100) unique, `color` CHAR(7).

**locations**: `id` INT auto, `name` VARCHAR(100) unique. Insert one row named "Main" with id 1 in schema.sql. Location 1 can never be deleted or renamed.

**items**:
- `id` INT auto
- `name` VARCHAR(200) required
- `description` TEXT null
- `photo` MEDIUMTEXT null (a JPEG data URL, see section 9)
- `unit` VARCHAR(40) null (piece, box, set, bag, kg, meter, or anything typed)
- `supplier` VARCHAR(200) null
- `category_id` INT null (foreign key to categories, ON DELETE SET NULL)
- `low_stock_at` INT null, default 1 (warn when total quantity is at or below this number; null means no warning)
- `created_at`, `updated_at` DATETIME

**item_tags**: `item_id`, `tag_id`, primary key on both, both foreign keys ON DELETE CASCADE.

**item_stock**: `item_id`, `location_id`, `qty` INT not negative, primary key on item_id + location_id, foreign keys ON DELETE CASCADE.

**stock_history**: `id` BIGINT auto, `item_id` INT null, `item_name` VARCHAR(200), `location_id` INT null, `location_name` VARCHAR(100), `delta` INT, `total_after` INT, `type` ENUM('adjust','new','edit','removed'), `created_at` DATETIME. History rows must survive when an item or location is deleted, so store the names in the row and do not cascade-delete history.

Total quantity of an item = sum of its `item_stock.qty`. Add an index on `stock_history.created_at`.

## 4. API (`api.php`, JSON in and out)

Every endpoint except login requires a valid session, otherwise return HTTP 401 `{"error":"Not signed in"}`. Every error returns `{"error":"readable message"}` with a suitable status code. Never show raw SQL errors to the browser.

- `POST ?action=login` body `{password}` -> start session. Wrong password: wait 0.5 s, return 401.
- `GET ?action=me` -> `{ok:true|false}`
- `POST ?action=logout`
- `GET ?action=all` -> one response with `items` (each with `tags` array of tag ids and `stock` object of location id -> qty, plus `total`), `categories`, `tags`, `locations`.
- `POST ?action=item_save` body = full item (id optional). Creates or updates the item, its tags and its stock rows in one transaction, and writes history rows (see section 8). Auto-creates unknown category and tag names with a random color from the palette.
- `POST ?action=item_adjust` body `{id, location_id, delta}` (delta is +1 or -1). Refuse to go below 0. Writes one history row of type `adjust`.
- `POST ?action=item_delete` body `{id}` -> writes one history row of type `removed` with delta = minus the total.
- `POST ?action=category_save`, `category_delete`, `tag_save`, `tag_delete` (save = add or recolor).
- `POST ?action=location_add`, `location_delete` (refuse if it still holds any stock; message: "Move the stock out of this location first.")
- `GET ?action=history&before=<id>&limit=50` -> newest first, paginated.
- `GET ?action=dashboard` -> numbers needed by the dashboard (section 7.1) so the browser does not have to download all history.

Validate everything on the server: name required and trimmed, quantities are whole numbers 0 or more, colors match `#rrggbb`, photo must start with `data:image/jpeg;base64,` and be under 300 KB.

## 5. Login

If not signed in, show only a centered card: title "Sign in", one password field, a "Sign in" button, and the message "Wrong password. Try again." on failure. Enter key submits. After success, load the app. Add a small "Sign out" link at the bottom of the Manage page. Session lasts 30 days. Cookie flags: httponly, samesite Lax, secure when on HTTPS.

## 6. Look and feel (apply everywhere)

**Colors** (define as CSS variables on `:root`, redefine for dark mode under `prefers-color-scheme: dark`):
- Light: background `#eceff3`, card `#ffffff`, soft surface `#f4f6f9`, text `#0f172a`, muted text `#5b6678`, border `#dbe0e8`, accent `#2447d6` (text on accent `#ffffff`), warning `#c8321a`, warning background `#fde8e3`, success `#1c8a5a`.
- Dark: background `#0c1018`, card `#151a24`, soft surface `#1c2230`, text `#e8ecf4`, muted `#93a0b5`, border `#2a3244`, accent `#8aa4ff` (text on accent `#0c1430`), warning `#ff8a70`, warning background `#2f1a16`.

**Fonts**: headings and big numbers use Bricolage Grotesque (weights 600 to 700); body uses DM Sans 15px with line-height 1.45. Quantities use tabular numbers.

**Shape**: cards radius 16px, buttons and inputs radius 10px, 1px borders, almost no shadows. Spacing steps: 4, 8, 12, 16, 24 px. Tap targets at least 40px high.

**Chips**: a chip uses its color for the border (70% opacity) and a 18% tint for the fill, text in the normal text color. Category chips have radius 7px, tag chips are fully round.

**Responsive**: mobile first. Item cards use a grid with `minmax(230px, 1fr)`. Max page width 1120px, centered. On phones the Add/Edit form is a bottom sheet (rounded top corners, max height 92%, scrolls inside); on screens wider than 600px it is a centered dialog 480px wide.

**Header** (sticky, slightly translucent with blur, border at the bottom): app name "Inventory" with a small accent-colored rounded square icon (three horizontal lines), and a segmented tab bar: **Dashboard | Items | History | Manage**. On phones the tab bar goes to a second row at full width. On the Items tab only, show the controls row below: search box with a magnifier icon, category dropdown ("All categories"), tag dropdown ("All tags"), location dropdown ("All locations", only visible when more than one location exists), "Export to Excel" button, and the primary "+ Add item" button.

**Text direction**: add `dir="auto"` to every text input, textarea, search box, and to every element that shows an item name, description, category, tag, supplier or location name.

**Other**: safe-area padding for iPhone notches (`env(safe-area-inset-*)`), `viewport-fit=cover`, respect `prefers-reduced-motion`, visible focus outlines (2px accent), all icon-only buttons have `aria-label`. Short status messages appear under the header in muted text and disappear after 3 seconds (for errors, 6 seconds).

## 7. Pages

The default page after login is the Dashboard.

### 7.1 Dashboard

From top to bottom:

1. **Status banner** (one card, full width):
   - No items yet: title "Your inventory is empty", text "Add your first item to see your stock here.", button "+ Add item".
   - Some items low: red tinted card, title "N item needs restocking" or "N items need restocking", text "X out of stock. Check the list below." (leave out the X part when nothing is at zero), button "See them" (opens Items filtered to low stock).
   - Otherwise: green tinted card, title "Everything is stocked up", text "N items, M units. Nothing is running low."
2. **Four number cards** in a row (wrap on small screens), each is a button: "Items" (count), "Units in stock" (sum of all quantities), "Low on stock" (count of items at or below their warning number, including out of stock), "Out of stock" (count with total 0). Low and Out turn red when above zero. Clicking Items or Units opens the Items tab with no filters; clicking Low or Out opens it with the "low stock only" filter.
3. **Needs restocking** (full width panel): up to 8 rows, most urgent first (lowest total first). Each row: round-cornered 42px thumbnail (photo, or the first letter of the name on the category color), name, line "Category · warns at N", and on the right "N left" or "Out of stock" in red plus an "Update" button that opens the Edit form. If more than 8, show a "See all N" button. If none: "Nothing is running low."
4. **Two-column panels** (one column on phones):
   - "Sold or used, last 14 days": column chart, one column per day, number above each non-zero column, weekday initial under it, today's label in bold. Sum text under the chart: "N units went out in 14 days." Only history rows of type `adjust` with a negative delta count. Empty: "Nothing has gone out yet. Tap - on an item when it leaves and this chart fills in."
   - "Fastest moving, 30 days": top 6 items by units that went out, as horizontal bars.
   - "Units by category": horizontal bars in each category's color; items without a category are grouped as "No category" in gray.
   - "Most used tags": top 8 tags by number of items, bars in the tag color.
   - "Units by location": bars per location; hide this panel when only "Main" exists.
   - "Recently updated": last 6 changed items, each "Name" on the left and "N units · 5 min ago" on the right (just now, N min ago, N h ago, N d ago).

### 7.2 Items

A grid of cards, sorted by name (use a collation that sorts Arabic and English sensibly). Above the grid, three small summary numbers like the Dashboard cards are not needed here; instead show a one-line result count: "12 items" or "3 of 12 items".

**Item card** (top to bottom):
- Photo area with 4:3 ratio. If there is no photo, show the first letter of the name, large, on a soft tint of the category color. If low stock, a small red pill "Low stock" at the top-left of the photo.
- Name (heading, wraps, auto direction).
- Description, gray, maximum 2 lines.
- Category chip and tag pills.
- Optional gray line "From <supplier>".
- When "All locations" is selected and more than one location exists: gray line "Main 5 · Warehouse 20" (only locations with stock).
- Footer row: a quantity stepper (round-cornered "-" button, big number, "+" button), then the unit in small gray text, then a quiet "Edit" button on the right.
  - When a single location is selected (or only Main exists), the stepper changes that location's quantity by 1 per tap and saves immediately (update the number on screen first, then save; if saving fails, restore the number and show the error). The "-" does nothing at 0.
  - When "All locations" is selected with more than one location, show only the total number (no buttons).
- Thin stock-level bar under the footer: filled width = total / (low_stock_at x 3) capped at 100% (if low_stock_at is 0 or empty use 3 as the base). Accent color normally, red when low.
- A card with low stock has a red border and the quantity number in red.

**Filters**: search matches name, description, category name and tag names (case-insensitive, also works with Arabic). The category, tag and location dropdowns combine with search. Choosing the "low stock only" filter (from the Dashboard) shows a small dismissible pill "Showing low stock only x" under the controls.

**Empty states**: no items at all: "Your stockroom is empty" + "Add your first item to start tracking what you have." + "+ Add item" button. Filters give nothing: "No matches" + "Try a different search or clear the filters."

### 7.3 History

Panel titled "Stock history". Rows grouped by day with a small gray heading such as "Sunday, 13 Dec". Each row: item name, second line "Location · Edited · 14:20" (add the type label only for new -> "New item", edit -> "Edited", removed -> "Item deleted"; nothing for plain adjustments), and on the right the change in a bold number: "+3" in green or "-3" in red. Load 50 rows, then a "Load more" button. Empty: "No changes yet. Every + and - you tap is recorded here."

### 7.4 Manage

Three panels:

- **Categories**: a row with a text input "New category name", a color picker (default from the palette, advance to the next palette color after each add) and "Add". Under it a list; each row has a color picker (saves on change), the name shown as a chip, "N items" in gray, and a "Delete" button. Deleting uses two taps: the first tap turns the button red and changes it to "Sure?" for 3 seconds; the second tap deletes. Items that used the category keep working but show "No category". Adding a name that already exists (ignoring upper/lower case) shows "<name> already exists." and does nothing.
- **Tags**: identical behavior.
- **Locations**: input "New location, e.g. Warehouse" and "Add". When only Main exists, the list says "Everything is in one place for now. Add a location only if you keep items in several places, such as a warehouse." Otherwise list each location with its total units and a "Delete" button (not for Main), same two-tap confirm, and the stock rule from section 4.

At the bottom: a "Sign out" link.

## 8. Add and Edit form

Opens as the bottom sheet or dialog described above. Title "Add item" or "Edit item". The first field (Name) gets keyboard focus when adding a new item.

**Always visible**, in this order:
1. Photo preview (if any) and a file input "Photo" (accept `image/*`; on phones this offers camera and gallery).
2. "Name" (required; if empty on Save, focus it and show "Please enter a name.").
3. Quantity: one number box per location (inputs show the location name as label; if only Main exists the label is just "Quantity"). Whole numbers, minimum 0, numeric keyboard on phones, default 0.

**Inside a collapsible "More details"** (closed when adding, open when editing):
4. "Description" (textarea, 3 rows, placeholder "Size, color, material, notes...").
5. "Category" (text input with suggestions from existing categories; typing a new name creates it on save).
6. "Tags (tap to pick, or type separated by commas)": a text field plus, below it, a row of all existing tags as tappable pills. Tapping a pill adds or removes it from the text field and highlights the pill; typing updates the highlights. Split typed text on `,` and on the Arabic comma `،`, trim, remove duplicates and blanks.
7. "Supplier (where you got it)" with suggestions from previously used suppliers.
8. "Unit" with suggestions: piece, box, set, bag, kg, meter, plus any used before. Placeholder "piece, box, set...".
9. "Warn me at or below": whole number, default 1 for new items, empty means no warning.

**Buttons**: "Save" (primary, takes remaining width), "Save & add another" (saves, then reopens an empty form with the name focused), "Cancel", and, only when editing, "Delete" in red. Delete asks inline: "Delete this item?" with "Yes, delete" and "No".

**History written on save**: for a new item, one row per location whose quantity is above 0, type `new`, delta = that quantity. For an edit, one row per location whose quantity changed, type `edit`, delta = new minus old. No row when nothing changed. `total_after` is the item's new total.

## 9. Photos

Resize in the browser before upload: longest side 360 px, JPEG quality 0.7, drawn on a canvas, sent as a data URL. Show the preview immediately. Editing an item without choosing a new photo keeps the old photo. Provide a small "Remove photo" link next to the preview.

## 10. Export to Excel

The "Export to Excel" button downloads `inventory.csv` generated in the browser from the loaded data (all items, not only filtered ones). Start the file with a UTF-8 BOM so Arabic opens correctly in Excel. Quote every cell and double any quotes inside. Columns in this order: Name, Category, Tags (joined with "; "), Description, Supplier, Unit, one column per location (named after the location), Total, Low-stock at, Status ("LOW" when low, otherwise "OK").

## 11. Rules to follow exactly

- An item is **low** when its warning number is set and its total is at or below it. An item is **out of stock** when its total is 0.
- Deleting a category or tag never deletes items.
- Locations other than Main can only be deleted when no item has stock there.
- Never let any quantity go below 0, in the browser or on the server.
- To save the host's hit limit, the page checks for changes made on another device only every 30 seconds, and only while the browser tab is visible (use `document.hidden`), plus once right after each save. It redraws without losing what you are typing in an open form.
- Always escape text that is inserted into the page (names, descriptions, etc.) so nothing typed can break the page.
- When the server cannot be reached, show "Can't reach the server. What you see may be out of date." and keep working with the data already loaded.
- Do not add prices, customers, barcodes, QR codes, or item grouping. Do not add features I did not ask for.

## 12. README must explain (simple English, numbered steps)

1. **Run it on my computer with XAMPP**: where to put the folder, start Apache and MySQL, create a database in phpMyAdmin, import `schema.sql`, edit `config.php` (host `localhost`, user `root`, empty password), open `http://localhost/inventory/`.
2. **Put it online for free with InfinityFree**:
   1. Create a free account at infinityfree.com and create a hosting account with a free subdomain (for example `yourname.rf.gd`). Free subdomains get a free SSL certificate, so the site opens with https.
   2. In the control panel open "MySQL Databases", create a database, and write down the database name, user, password and the host name (it is not `localhost`).
   3. Open phpMyAdmin from the panel, select the database, and import `schema.sql`.
   4. On my computer, edit `config.php` with those four values and choose my own `APP_PASSWORD`.
   5. Upload all files into the `htdocs` folder (File Manager in the panel, or an FTP program).
   6. Open the subdomain and sign in.
   7. Say clearly what to do if something fails: blank page (turn on PHP errors temporarily), "Cannot connect to the database" (re-check the host name), "Wrong password" loop (cookies or HTTPS), Arabic shown as question marks (database must be utf8mb4).
3. **Free hosting warnings** (include as a short box): free hosting has no guarantee of uptime, accounts can be suspended if the limits are exceeded (5 GB disk, about 50,000 hits per day), no email is provided, and I should not leave the only copy of my data there.
4. **Backups**: export the whole database from phpMyAdmin (Export, Quick, SQL) every week or two and keep the file on my computer. Also explain how to restore with Import. The Excel export does not include photos or history, so it is not a backup.
5. **Change the password**: edit `APP_PASSWORD` in `config.php` and upload the file again.
6. **Moving to other hosting later**: export the database, import it on the new host, upload the files, edit `config.php`.

## 13. Before you say you are finished

Run the app and test, then give me a checklist with pass or fail for each: sign in and sign out; add an item with only photo, name and quantity; "Save & add another"; edit every field; Arabic name and Arabic search; tap + and - and see the history; low-stock border and dashboard banner; filters; add a second location and check the breakdown and the stepper behavior; delete a category and a tag; export the CSV and open it; dark mode; a 375 px wide phone screen; keyboard use of the form. Fix anything that fails before reporting.
