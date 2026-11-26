<?php
// Tiny .env loader. The .env file lives in the project root, outside public/.
function env(string $key, $default = null)
{
    static $vars = null;

    if ($vars === null) {
        $vars = [];
        $file = dirname(__DIR__) . '/.env';

        if (is_file($file)) {
            foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                $line = trim($line);
                if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
                    continue;
                }
                [$k, $v] = explode('=', $line, 2);
                $vars[trim($k)] = trim(trim($v), "\"'");
            }
        }
    }

    if (array_key_exists($key, $vars)) {
        return $vars[$key];
    }

    $fromServer = getenv($key);
    return $fromServer !== false ? $fromServer : $default;
}
