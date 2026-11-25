# GymTrack Exercise Library Widget

A framework-free, embeddable JavaScript widget that displays exercise records from the existing GymTrack database. It uses a Custom Element (`<gymtrack-widget>`) and Shadow DOM to isolate the widget's HTML and CSS from the host page.

## Package contents

- `gymtrack-widget.js` — browser widget
- `package.json` — package metadata
- `demo.html` — sample external page using one script tag
- `../backend/api_items.php` — read-only API adapter for the existing `exercises` table
- `../backend/router.php` — router additions for the API and widget script

## Actual GymTrack database mapping

This widget uses the `exercises` table from `small_gym_db.sql`, which contains:

- `exercise_id`
- `exercise_name`
- `muscle_group`

The API maps the database fields to the assignment's item response shape:

| API field | Database value |
|---|---|
| `id` | `exercise_id` |
| `title` | `exercise_name` |
| `description` | `muscle_group` plus "exercise" |
| `category` | `muscle_group` |
| `price` | `0` (exercises are not products for sale) |
| `image` | Existing GymTrack `public/Images` asset selected by muscle group |
| `created_at` | `null` (the exercises table has no timestamp column) |
| `link` | GymTrack `/workout.html` |

No new database table is required.

## API endpoints

### List exercises

`GET https://YOUR-GYMTRACK-HOST/api/items`

Optional query parameters:

- `q` — searches `exercise_name` and `muscle_group`
- `sort` — `name_asc`, `name_desc`, or `muscle_group`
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
      "created_at": null,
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
    "created_at": null,
    "link": "https://YOUR-GYMTRACK-HOST/workout.html"
  }
}
```

An unknown ID returns HTTP `404`. A missing or incorrect API key returns HTTP `401`.

## Installation into the GymTrack project

Copy the files into the project root (the directory containing `backend/` and `public/`):

```text
GymTrack/
├── backend/
│   ├── api_items.php          # add this new file
│   ├── router.php             # merge/replace with supplied updated router
│   └── db.php                 # keep the existing file
├── public/
│   ├── Images/
│   └── ...                    # keep all existing public files
└── widget/
    ├── gymtrack-widget.js
    ├── package.json
    ├── README.md
    └── demo.html
```

Do not replace or delete your existing `db.php`. The API includes it and looks for a `mysqli` connection named `$conn`, `$mysqli`, `$connection`, or `$con`. If your `db.php` uses another variable name or PDO, adjust the connection assignment in `api_items.php`.

The supplied router preserves existing `/backend/*.php` and frontend file routing, adds `/api/items` and `/api/items/{id}`, and serves `/widget/gymtrack-widget.js`.

## Server configuration

Set these as server environment variables:

```text
GYMTRACK_WIDGET_API_KEY=replace-with-a-long-random-read-only-key
GYMTRACK_WIDGET_ALLOWED_ORIGINS=https://external-demo.example.com
```

For more than one allowed external site, separate exact origins with commas. Do not use `*` for allowed origins when the API uses an API key.

PHP must receive these environment variables through its web-server/PHP-FPM configuration. Merely creating a `.env` file does not make PHP load it.

### Local PHP built-in server

From the project root:

```bash
GYMTRACK_WIDGET_API_KEY='replace-with-a-long-random-key' \
GYMTRACK_WIDGET_ALLOWED_ORIGINS='http://localhost:5500' \
php -S 127.0.0.1:8000 -t public backend/router.php
```

If your shell or PHP setup does not pass environment variables this way, configure them in your server environment before starting PHP.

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
3. Configure the API key and allowed origin in the PHP server environment.
4. Test `GET /api/items` with the correct `X-API-Key` header.
5. Test `GET /api/items/1`.
6. Confirm a wrong key returns HTTP `401`.
7. Open `demo.html` from a separate local web origin or external site and confirm the widget loads.
8. Inspect the `<gymtrack-widget>` element in DevTools and confirm it contains a `#shadow-root`.
9. Change the host page CSS and confirm the widget's internal styling remains isolated.

## Dependencies

No npm runtime dependencies or build step are required. The widget is plain browser JavaScript.
