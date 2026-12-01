<?php
declare(strict_types=1);
/**
 * Instalador de un solo uso para un hosting nuevo: escribe el .env.
 * - Solo funciona si el .env NO existe.
 * - Exige la clave de instalación (aquí solo está su huella SHA-256, no la clave).
 * - Prueba la conexión a la base de datos antes de escribir nada.
 * Se borra del repositorio apenas se usa.
 */
header('Content-Type: application/json; charset=utf-8');
header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');
$out = function (array $d, int $c = 200): never { http_response_code($c); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; };

const INSTALL_HASH = 'a71e9406631a1a0ef7e3ef2819d3540d2582971e66c21980fc869e51a65d3e7b';
$envFile = dirname(__DIR__) . '/.env';
if (is_file($envFile)) { $out(['ok' => false, 'error' => 'Ya instalado'], 404); }
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { $out(['ok' => false, 'error' => 'No encontrado'], 404); }
if (!hash_equals(INSTALL_HASH, hash('sha256', (string) ($_SERVER['HTTP_X_INSTALL_TOKEN'] ?? '')))) { usleep(500000); $out(['ok' => false, 'error' => 'No autorizado'], 401); }

$in = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($in)) { $out(['ok' => false, 'error' => 'JSON inválido'], 422); }
$allowed = ['COUNTRY','SITE_URL','DB_HOST','DB_NAME','DB_USER','DB_PASS','MASTERSHOP_API_KEY','MASTERSHOP_BASE_URL','WEBHOOK_URL',
            'WEBHOOK_TOKEN','APP_SECRET','API_TOKEN','ORDER_PREFIX','FALLBACK_EMAIL','APP_TIMEZONE','FULFILLMENT'];
$lines = [];
foreach ($allowed as $k) {
    $v = (string) ($in[$k] ?? '');
    if (preg_match('/[\r\n]/', $v)) { $out(['ok' => false, 'error' => "Valor inválido en $k"], 422); }
    // El cargador del .env no quita escapes: el valor va tal cual. Rechaza lo que leería mal (espacio + #, comillas en los bordes).
    if (preg_match('/\s#|←/u', $v) || preg_match('/^["\']|["\']$/', $v)) { $out(['ok' => false, 'error' => "Valor no soportado en $k"], 422); }
    $lines[] = $k . '=' . $v;
}
try {
    new PDO('mysql:host=' . ($in['DB_HOST'] ?? 'localhost') . ';dbname=' . ($in['DB_NAME'] ?? '') . ';charset=utf8mb4',
            (string) ($in['DB_USER'] ?? ''), (string) ($in['DB_PASS'] ?? ''), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 10]);
} catch (PDOException $e) {
    $out(['ok' => false, 'error' => 'La base de datos no conecta: ' . preg_replace('/using password: \w+/', '', $e->getMessage())], 422);
}
if (file_put_contents($envFile, implode("\n", $lines) . "\n", LOCK_EX) === false) { $out(['ok' => false, 'error' => 'No se pudo escribir el .env'], 500); }
@chmod($envFile, 0600);
$out(['ok' => true]);
