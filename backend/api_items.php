<?php
declare(strict_types=1);

/**
 * GymTrack Exercise Library API
 *
 * GET /api/items
 * GET /api/items/{id}
 *
 * Uses the GymTrack `exercises` table:
 *   exercise_id, exercise_name, muscle_group, price, created_at
 *
 * Query parameters for the list:
 *   q      search in name and muscle group
 *   sort   newest (default), oldest, price_asc, price_desc
 *          (name_asc, name_desc and muscle_group are also accepted)
 *   page   page number, 12 records per page
 *
 * Configuration (read from the .env file in the project root, see .env.example):
 *   API_KEY                 key that clients send in the X-API-Key header
 *   CORS_ALLOWED_ORIGINS    comma-separated exact origins allowed to call the API
 * (The older GYMTRACK_WIDGET_API_KEY / GYMTRACK_WIDGET_ALLOWED_ORIGINS names
 *  still work as fallbacks, and real server environment variables also work.)
 */

require_once __DIR__ . '/env.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function gymtrackJsonResponse(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

// Handle CORS preflight before checking the API key.
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowedOrigins = array_values(array_filter(array_map(
    'trim',
    explode(',', (string) env('CORS_ALLOWED_ORIGINS', env('GYMTRACK_WIDGET_ALLOWED_ORIGINS', '')))
)));

if ($origin !== '' && in_array($origin, $allowedOrigins, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
    header('Access-Control-Allow-Methods: GET, OPTIONS');
    header('Access-Control-Allow-Headers: X-API-Key, Content-Type');
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET, OPTIONS');
    gymtrackJsonResponse(405, ['error' => 'Method not allowed.']);
}

$expectedKey = (string) env('API_KEY', env('GYMTRACK_WIDGET_API_KEY', ''));
if ($expectedKey === '') {
    gymtrackJsonResponse(500, ['error' => 'API key is not configured on the server. Set API_KEY in .env.']);
}

$providedKey = $_SERVER['HTTP_X_API_KEY'] ?? '';
if ($providedKey === '' || !hash_equals($expectedKey, $providedKey)) {
    gymtrackJsonResponse(401, ['error' => 'Invalid or missing API key.']);
}

require_once __DIR__ . '/db.php';

// Reuse the mysqli connection created by the existing db.php.
// Common variable names are supported to reduce integration changes.
$db = null;
foreach (['conn', 'mysqli', 'connection', 'con'] as $connectionVariable) {
    if (isset($$connectionVariable) && $$connectionVariable instanceof mysqli) {
        $db = $$connectionVariable;
        break;
    }
}

if (!$db instanceof mysqli) {
    error_log('GymTrack widget API: db.php did not expose a mysqli connection as $conn, $mysqli, $connection, or $con.');
    gymtrackJsonResponse(500, ['error' => 'Database connection is unavailable.']);
}

try {
    $requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $exerciseId = null;

    if (preg_match('#/api/items/([1-9][0-9]*)/?$#', $requestPath, $matches)) {
        $exerciseId = (int)$matches[1];
    }

    $scheme = (
        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
    ) ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $baseUrl = $scheme . '://' . $host;

    // These image files already exist in the GymTrack public/Images folder.
    $imageByMuscleGroup = [
        'chest' => '/public/Images/strength.jpg',
        'back' => '/public/Images/strength.jpg',
        'shoulders' => '/public/Images/strength.jpg',
        'biceps' => '/public/Images/strength.jpg',
        'triceps' => '/public/Images/strength.jpg',
        'legs' => '/public/Images/strengthandpowerbackground.jpg',
        'core' => '/public/Images/hiit.jpg',
        'cardio' => '/public/Images/cardio.jpg'
    ];

    $mapExercise = static function (array $row) use ($baseUrl, $imageByMuscleGroup): array {
        $muscleGroup = (string)$row['muscle_group'];
        $imagePath = $imageByMuscleGroup[strtolower($muscleGroup)] ?? '/public/Images/GymImage.jpg';

        return [
            'id' => (string)$row['exercise_id'],
            'title' => (string)$row['exercise_name'],
            'description' => $muscleGroup . ' exercise',
            'category' => $muscleGroup,
            'price' => (float)$row['price'],
            'image' => $baseUrl . $imagePath,
            'created_at' => (string)$row['created_at'],
            'link' => $baseUrl . '/public/workout.html'
        ];
    };

    if ($exerciseId !== null) {
        $stmt = $db->prepare(
            'SELECT exercise_id, exercise_name, muscle_group, price, created_at
             FROM exercises
             WHERE exercise_id = ?
             LIMIT 1'
        );
        if (!$stmt) {
            throw new RuntimeException('Could not prepare exercise lookup.');
        }

        $stmt->bind_param('i', $exerciseId);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();

        if (!$row) {
            gymtrackJsonResponse(404, ['error' => 'Exercise not found.']);
        }

        gymtrackJsonResponse(200, [
            'team' => 'GymTrack',
            'item' => $mapExercise($row)
        ]);
    }

    $search = trim((string)($_GET['q'] ?? ''));
    $sort = (string)($_GET['sort'] ?? 'newest');
    $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
    $page = ($page !== false && $page > 0) ? $page : 1;

    // Whitelist: user input is only used as a key, never placed in the SQL.
    $allowedSorts = [
        'newest' => 'created_at DESC, exercise_id DESC',
        'oldest' => 'created_at ASC, exercise_id ASC',
        'price_asc' => 'price ASC, exercise_name ASC',
        'price_desc' => 'price DESC, exercise_name ASC',
        'name_asc' => 'exercise_name ASC, exercise_id ASC',
        'name_desc' => 'exercise_name DESC, exercise_id DESC',
        'muscle_group' => 'muscle_group ASC, exercise_name ASC'
    ];
    $orderBy = $allowedSorts[$sort] ?? $allowedSorts['newest'];

    $limit = 12;
    $offset = ($page - 1) * $limit;

    if ($search !== '') {
        $like = '%' . $search . '%';
        $sql = "
            SELECT exercise_id, exercise_name, muscle_group, price, created_at
            FROM exercises
            WHERE exercise_name LIKE ? OR muscle_group LIKE ?
            ORDER BY {$orderBy}
            LIMIT ? OFFSET ?
        ";
        $stmt = $db->prepare($sql);
        if (!$stmt) {
            throw new RuntimeException('Could not prepare exercise list query.');
        }
        $stmt->bind_param('ssii', $like, $like, $limit, $offset);
    } else {
        $sql = "
            SELECT exercise_id, exercise_name, muscle_group, price, created_at
            FROM exercises
            ORDER BY {$orderBy}
            LIMIT ? OFFSET ?
        ";
        $stmt = $db->prepare($sql);
        if (!$stmt) {
            throw new RuntimeException('Could not prepare exercise list query.');
        }
        $stmt->bind_param('ii', $limit, $offset);
    }

    $stmt->execute();
    $result = $stmt->get_result();
    $items = [];

    while ($row = $result->fetch_assoc()) {
        $items[] = $mapExercise($row);
    }

    $stmt->close();

    gymtrackJsonResponse(200, [
        'team' => 'GymTrack',
        'items' => $items
    ]);
} catch (Throwable $error) {
    error_log('GymTrack widget API error: ' . $error->getMessage());
    gymtrackJsonResponse(500, ['error' => 'Unable to retrieve GymTrack exercises.']);
}
