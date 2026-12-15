<?php

namespace Cycsa\App\Middleware;

/**
 * Middleware para validar token CSRF.
 */
class CsrfMiddleware
{
    /**
     * Maneja la petición entrante.
     *
     * @return bool
     */
    public function handle(): bool
    {
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            @session_start();
        }

        $metodo = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if (in_array($metodo, ['POST', 'PUT', 'DELETE', 'PATCH'], true)) {
            $headers = function_exists('getallheaders') ? (getallheaders() ?: []) : [];
            $headersLower = array_change_key_case($headers, CASE_LOWER);
            $tokenRecibido = (string)(
                $_POST['csrf_token']
                ?? $headersLower['x-csrf-token']
                ?? $_SERVER['HTTP_X_CSRF_TOKEN']
                ?? ''
            );

            // Soporte para cuerpos JSON con csrf_token
            if ($tokenRecibido === '' && stripos((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') !== false) {
                $rawBody = @file_get_contents('php://input');
                if (is_string($rawBody) && $rawBody !== '') {
                    $decoded = json_decode($rawBody, true);
                    if (is_array($decoded) && !empty($decoded['csrf_token']) && is_string($decoded['csrf_token'])) {
                        $tokenRecibido = $decoded['csrf_token'];
                    }
                }
            }

            if ($tokenRecibido === '' || empty($_SESSION['csrf_token']) || !hash_equals((string)$_SESSION['csrf_token'], $tokenRecibido)) {
                if (!headers_sent()) {
                    header('HTTP/1.1 403 Forbidden');
                    header('Content-Type: application/json; charset=utf-8');
                }
                echo json_encode(['ok' => false, 'mensaje' => 'Token CSRF inválido o faltante.', 'codigo' => 403], JSON_UNESCAPED_UNICODE);
                exit;
            }
        } else {
            // Generar token en GET si no existe
            if (empty($_SESSION['csrf_token'])) {
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            }
        }

        return true;
    }
}

