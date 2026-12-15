<?php

namespace Cycsa\App\Middleware;

/**
 * Middleware para bloqueo/limitación de intentos de login o peticiones.
 */
class RateLimitMiddleware
{
    private const MAX_INTENTOS = 5;
    private const TIEMPO_BLOQUEO = 900; // 15 minutos
    private const MAX_PUBLIC_REQ_VENTANA = 30;
    private const VENTANA_SEGUNDOS = 60;

    /**
     * Maneja la petición entrante.
     * Combina bloqueo por intentos fallidos en sesión + límite por ventana deslizante por IP/ruta en disco.
     *
     * @return bool
     */
    public function handle(): bool
    {
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            @session_start();
        }

        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
        $keyBloqueo = "bloqueo_{$ip}";
        $keyIntentos = "intentos_{$ip}";

        if (isset($_SESSION[$keyBloqueo]) && $_SESSION[$keyBloqueo] > time()) {
            $faltan = $_SESSION[$keyBloqueo] - time();
            if (!headers_sent()) {
                header('HTTP/1.1 429 Too Many Requests');
                header('Content-Type: application/json; charset=utf-8');
                header('Retry-After: ' . max(1, $faltan));
            }
            echo json_encode(['ok' => false, 'mensaje' => "Demasiados intentos. Intente nuevamente en {$faltan} segundos.", 'codigo' => 429], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if (isset($_SESSION[$keyIntentos]) && $_SESSION[$keyIntentos] >= self::MAX_INTENTOS) {
            $_SESSION[$keyBloqueo] = time() + self::TIEMPO_BLOQUEO;
            $_SESSION[$keyIntentos] = 0;
            if (!headers_sent()) {
                header('HTTP/1.1 429 Too Many Requests');
                header('Content-Type: application/json; charset=utf-8');
                header('Retry-After: ' . self::TIEMPO_BLOQUEO);
            }
            echo json_encode(['ok' => false, 'mensaje' => 'Máximo de intentos superado. Su IP ha sido bloqueada temporalmente.', 'codigo' => 429], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // Control de tasa por IP y ruta (protección contra scraping/enumeración en endpoints públicos)
        $uri = parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
        if (!self::consumirCuotaVentana($ip, $uri, self::MAX_PUBLIC_REQ_VENTANA, self::VENTANA_SEGUNDOS)) {
            if (!headers_sent()) {
                header('HTTP/1.1 429 Too Many Requests');
                header('Content-Type: application/json; charset=utf-8');
                header('Retry-After: ' . self::VENTANA_SEGUNDOS);
            }
            echo json_encode(['ok' => false, 'mensaje' => 'Límite de solicitudes excedido. Espere un momento e intente nuevamente.', 'codigo' => 429], JSON_UNESCAPED_UNICODE);
            exit;
        }

        return true;
    }

    /**
     * Evalúa y registra una petición dentro de una ventana deslizante en storage/cache/ratelimit.
     */
    public static function consumirCuotaVentana(string $ip, string $ruta, int $maxPeticiones = 30, int $ventanaSegundos = 60): bool
    {
        $dir = dirname(__DIR__, 2) . '/storage/cache/ratelimit';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $clave = hash('sha256', $ip . '|' . $ruta);
        $archivo = $dir . '/' . $clave . '.json';
        $ahora = time();
        $limite = $ahora - $ventanaSegundos;

        $fp = @fopen($archivo, 'c+');
        if (!$fp) {
            return true;
        }
        try {
            if (flock($fp, LOCK_EX)) {
                $contenido = stream_get_contents($fp);
                $marcas = is_string($contenido) && $contenido !== '' ? json_decode($contenido, true) : [];
                if (!is_array($marcas)) {
                    $marcas = [];
                }
                $marcas = array_values(array_filter($marcas, static fn($ts): bool => is_int($ts) && $ts > $limite));
                if (count($marcas) >= $maxPeticiones) {
                    flock($fp, LOCK_UN);
                    return false;
                }
                $marcas[] = $ahora;
                ftruncate($fp, 0);
                rewind($fp);
                fwrite($fp, json_encode($marcas));
                fflush($fp);
                flock($fp, LOCK_UN);
            }
        } finally {
            fclose($fp);
        }

        return true;
    }
}

