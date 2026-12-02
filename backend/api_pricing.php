<?php
declare(strict_types=1);

/**
 * GymTrack Membership Pricing API
 *
 * GET /api/pricing
 *
 * Uses the GymTrack `membership_types` table:
 *   membership_type_id, type_name, price, duration_days
 *
 * Same protection as /api/items: the X-API-Key header must match API_KEY in .env,
 * and browsers may only call it from origins listed in CORS_ALLOWED_ORIGINS.
 */

require_once __DIR__ . '/env.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function gymtrackPricingResponse(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode(
    $payload,
    JSON_UNESCAPED_SLASHES |
    JSON_UNESCAPED_UNICODE |
    JSON_PRETTY_PRINT
);
    exit;
}

// CORS (same rules as api_items.php).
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
    gymtrackPricingResponse(405, ['error' => 'Method not allowed.']);
}

// API key check.
$expectedKey = (string) env('API_KEY', env('GYMTRACK_WIDGET_API_KEY', ''));
if ($expectedKey === '') {
    gymtrackPricingResponse(500, ['error' => 'API key is not configured on the server. Set API_KEY in .env.']);
}

$providedKey = $_SERVER['HTTP_X_API_KEY'] ?? '';
if ($providedKey === '' || !hash_equals($expectedKey, $providedKey)) {
    gymtrackPricingResponse(401, ['error' => 'Invalid or missing API key.']);
}

require_once __DIR__ . '/db.php';

$db = null;
foreach (['conn', 'mysqli', 'connection', 'con'] as $connectionVariable) {
    if (isset($$connectionVariable) && $$connectionVariable instanceof mysqli) {
        $db = $$connectionVariable;
        break;
    }
}

if (!$db instanceof mysqli) {
    error_log('GymTrack pricing API: db.php did not expose a mysqli connection.');
    gymtrackPricingResponse(500, ['error' => 'Database connection is unavailable.']);
}

try {
    $stmt = $db->prepare(
        'SELECT membership_type_id, type_name, price, duration_days
         FROM membership_types
         ORDER BY duration_days ASC, membership_type_id ASC'
    );
    if (!$stmt) {
        throw new RuntimeException('Could not prepare the membership type query.');
    }
    $stmt->execute();
    $result = $stmt->get_result();
    if (!$result) {
        $stmt->close();
        throw new RuntimeException('Could not read membership types.');
    }

    $rows = [];
    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
    }
    $stmt->close();

    // The shortest plan is the baseline used to work out how much longer plans save.
    $baselinePerMonth = null;
    if ($rows) {
        $first = $rows[0];
        $days = max(1, (int) $first['duration_days']);
        $baselinePerMonth = ((float) $first['price']) / $days * 30;
    }

    $plans = [];
    foreach ($rows as $row) {
        $price = (float) $row['price'];
        $days = max(1, (int) $row['duration_days']);
        $perMonth = round($price / $days * 30, 2);

        $savings = 0;
        if ($baselinePerMonth !== null && $baselinePerMonth > 0 && $perMonth < $baselinePerMonth) {
            $savings = (int) round((1 - $perMonth / $baselinePerMonth) * 100);
        }

        $plans[] = [
            'id' => (string) $row['membership_type_id'],
            'name' => (string) $row['type_name'],
            'price' => $price,
            'currency' => 'PHP',
            'duration_days' => $days,
            'price_per_month' => $perMonth,
            'savings_percent' => $savings
        ];
    }

    gymtrackPricingResponse(200, [
        'team' => 'GymTrack',
        'currency' => 'PHP',
        'plans' => $plans
    ]);
} catch (Throwable $error) {
    error_log('GymTrack pricing API error: ' . $error->getMessage());
    gymtrackPricingResponse(500, ['error' => 'Unable to retrieve GymTrack pricing.']);
}
