# GymTrack Exercise Library Widget

A framework-free, embeddable JavaScript widget that displays exercise records from the existing GymTrack database. It uses a Custom Element (`<gymtrack-widget>`) and Shadow DOM to isolate the widget's HTML and CSS from the host page.

## Package contents

- `gymtrack-widget.js` — browser widget
- `package.json` — package metadata
- `../backend/api_items.php` — read-only API adapter for the existing `exercises` table
- `../backend/api_pricing.php` — read-only API for the `membership_types` pricing table
- `../backend/router.php` — router additions for the API and widget script

## Actual GymTrack database mapping

This widget uses the `exercises` table from `312team-mulong-mid.sql`, which contains:

- `exercise_id`
- `exercise_name`
- `muscle_group`
- `price` (decimal, default `0.00`)
- `created_at` (datetime, set automatically when a row is added)

The API maps the database fields to the assignment's item response shape:

| API field | Database value |
|---|---|
| `id` | `exercise_id` |
| `title` | `exercise_name` |
| `description` | `muscle_group` plus "exercise" |
| `category` | `muscle_group` |
| `price` | `price` (a number; `0` unless you set a value) |
| `image` | Existing GymTrack `public/Images` asset selected by muscle group |
| `created_at` | `created_at` (for example `2026-09-01 08:00:00`) |
| `link` | GymTrack `/workout.html` |

No new table is required. If you imported an older copy of the database, run `api_migration.sql` once to add the `price` and `created_at` columns.

## API endpoints

### List exercises

`GET https://YOUR-GYMTRACK-HOST/api/items`

Optional query parameters:

- `q` — searches `exercise_name` and `muscle_group`
- `sort` — `newest` (default), `oldest`, `price_asc`, `price_desc`; the widget also uses `name_asc`, `name_desc` and `muscle_group`
- `page` — page number, 12 exercises per page

Required header:

`X-API-Key: YOUR_READ_ONLY_WIDGET_KEY`

Response shape:

```json
{
  "team": "GymTrack",
  "items": [
    {
      "id": "1",
      "title": "Bench Press",
      "description": "Chest exercise",
      "category": "Chest",
      "price": 0,
      "image": "https://YOUR-GYMTRACK-HOST/Images/strength.jpg",
      "created_at": "2026-09-01 08:00:00",
      "link": "https://YOUR-GYMTRACK-HOST/workout.html"
    }
  ]
}
```

### Get one exercise

`GET https://YOUR-GYMTRACK-HOST/api/items/1`

Returns the same item fields under the `item` key:

```json
{
  "team": "GymTrack",
  "item": {
    "id": "1",
    "title": "Bench Press",
    "description": "Chest exercise",
    "category": "Chest",
    "price": 0,
    "image": "https://YOUR-GYMTRACK-HOST/Images/strength.jpg",
    "created_at": "2026-09-01 08:00:00",
    "link": "https://YOUR-GYMTRACK-HOST/workout.html"
  }
}
```

An unknown ID returns HTTP `404`. A missing or incorrect API key returns HTTP `401`.

### Membership pricing

`GET https://YOUR-GYMTRACK-HOST/api/pricing`

Returns the gym's membership plans from the existing `membership_types` table (no new table or migration needed). It uses the same `X-API-Key` header and CORS rules as `/api/items`; a missing or wrong key returns HTTP `401`.

```json
{
  "team": "GymTrack",
  "currency": "PHP",
  "plans": [
    {
      "id": "1",
      "name": "Monthly",
      "price": 1500,
      "currency": "PHP",
      "duration_days": 30,
      "price_per_month": 1500,
      "savings_percent": 0
    },
    {
      "id": "4",
      "name": "Annual",
      "price": 12000,
      "currency": "PHP",
      "duration_days": 365,
      "price_per_month": 986.3,
      "savings_percent": 34
    }
  ]
}
```

`price_per_month` is the plan price spread over 30 days, and `savings_percent` compares it to the shortest plan (Monthly).

### Pricing tab in the widget

The widget has two tabs: **Exercises** and **Pricing**. The Pricing tab is only shown when the script tag has a `data-api-key`, and its plans are loaded the first time the tab is opened. By default the widget calls `/api/pricing` on the same host as `data-api-url`. To use a different URL, add `data-pricing-url="https://YOUR-GYMTRACK-HOST/api/pricing"` to the script tag.

## Installation into the GymTrack project

Copy the files into the project root (the directory containing `backend/` and `public/`):

```text
GymTrack/
├── backend/
│   ├── api_items.php          # add this new file
│   ├── api_pricing.php        # add this new file
│   ├── router.php             # merge/replace with supplied updated router
│   ├── env.php                # reads the .env file
│   └── db.php                 # keep the existing file
├── public/
│   ├── Images/
│   └── ...                    # keep all existing public files
└── widget/
    ├── gymtrack-widget.js
    ├── package.json
    └── README.md
```

Do not replace or delete your existing `db.php`. The API includes it and looks for a `mysqli` connection named `$conn`, `$mysqli`, `$connection`, or `$con`. If your `db.php` uses another variable name or PDO, adjust the connection assignment in `api_items.php`.

The supplied router preserves existing `/backend/*.php` and frontend file routing, adds `/api/items` and `/api/items/{id}`, and serves `/widget/gymtrack-widget.js`.

## Server configuration (.env)

Copy `.env.example` (project root) to `.env` and fill it in. `.env` is already listed in `.gitignore`, so it is never committed.

```text
DB_HOST=localhost
DB_NAME=312team-mulong-mid
DB_USER=root
DB_PASS=
API_KEY=replace-with-a-long-random-key
CORS_ALLOWED_ORIGINS=https://external-demo.example.com
```

- `DB_*` are the database credentials used by `backend/db.php`. Use a dedicated limited user on the server, not `root`.

- `API_KEY` is the key the widget (and any other client) sends in the `X-API-Key` header. Generate one with `php -r "echo bin2hex(random_bytes(32));"`.
- `CORS_ALLOWED_ORIGINS` lists the exact origins allowed to call the API from a browser. For more than one site, separate them with commas and no trailing slash. Do not use `*`.
- `backend/env.php` loads this file on every request, so you do not need to restart the server after editing it.
- Keep `.env` in the project root, outside `public/`, so it cannot be downloaded. On the Linux server, also block dotfiles in Nginx and set permissions with `chmod 640 .env`.
- Real server environment variables with the same names also work, and take effect if the key is missing from `.env`.

### Local PHP built-in server

From the project root:

```bash
php -S localhost:8080 -t public backend/router.php
```

`-t public` is required so images and pages are served from the `public` folder.

## Embed on another website using one script tag

Host `widget/gymtrack-widget.js` at the public URL `/widget/gymtrack-widget.js`. The external page needs only this script tag:

```html
<script
  src="https://YOUR-GYMTRACK-HOST/widget/gymtrack-widget.js"
  data-api-url="https://YOUR-GYMTRACK-HOST/api/items"
  data-api-key="YOUR_READ_ONLY_WIDGET_KEY"
  defer>
</script>
```

The script registers the custom element and automatically inserts it into the page. No separate `<gymtrack-widget>` tag is required.

Optional: use `data-target="#widget-slot"` to mount inside a specific element. The host page must then contain `<div id="widget-slot"></div>`.

## Security

- A key placed in a browser script tag is visible to visitors. Use a dedicated, restricted, read-only widget key; never expose database credentials or admin keys.
- Restrict CORS to the exact external origins you control. CORS is not authentication.
- Use HTTPS for the widget script and API.
- Add server-side rate limiting if this is exposed publicly.
- Do not commit real secrets to source control.

## Test checklist

1. Confirm the `exercises` table exists in the GymTrack database.
2. Confirm `db.php` exposes a working `mysqli` connection using one of the supported variable names.
3. Set `API_KEY` and `CORS_ALLOWED_ORIGINS` in `.env`.
4. Test `GET /api/items` with the correct `X-API-Key` header.
5. Test `GET /api/items/1` and `GET /api/pricing`.
6. Confirm a wrong key returns HTTP `401`.
7. Open a page on a separate origin (for example `http://localhost:5500`) that contains the script tag, and confirm the widget loads. Its origin must be listed in `CORS_ALLOWED_ORIGINS`.
8. Inspect the `<gymtrack-widget>` element in DevTools and confirm it contains a `#shadow-root`.
9. Change the host page CSS and confirm the widget's internal styling remains isolated.

## Dependencies

No npm runtime dependencies or build step are required. The widget is plain browser JavaScript.
