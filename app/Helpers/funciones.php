<?php

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
use Dompdf\Dompdf;
use Dompdf\Options;
if (!function_exists('array_is_list')) {
    function array_is_list(array $arr): bool {
        if ($arr === []) {
            return true;
        }
        return array_keys($arr) === range(0, count($arr) - 1);
    }
}
/**
 * Parsea una cadena (separada por coma, punto y coma o espacios/saltos de línea) o un arreglo
 * de correos electrónicos y retorna únicamente direcciones válidas deduplicadas.
 *
 * @param string|array<int, string>|null $entrada
 * @return array<int, string>
 */
function parsearListaCorreos(string|array|null $entrada): array {
    if ($entrada === null || $entrada === '' || $entrada === []) {
        return [];
    }

    $brutos = [];
    if (is_array($entrada)) {
        foreach ($entrada as $item) {
            if (is_string($item) && trim($item) !== '') {
                $partes = preg_split('/[\s,;]+/', trim($item)) ?: [];
                foreach ($partes as $p) {
                    if ($p !== '') {
                        $brutos[] = $p;
                    }
                }
            }
        }
    } else {
        $brutos = preg_split('/[\s,;]+/', trim($entrada)) ?: [];
    }

    $validos = [];
    $vistos = [];
    foreach ($brutos as $correo) {
        $correo = trim($correo);
        if ($correo === '') {
            continue;
        }
        if (filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            $clave = strtolower($correo);
            if (!isset($vistos[$clave])) {
                $vistos[$clave] = true;
                $validos[] = $correo;
            }
        }
    }

    return $validos;
}

/**
 * Envía un correo electrónico utilizando PHPMailer.
 * Soporta múltiples destinatarios en $para y $cc (cadena separada por coma/punto y coma o arreglo).
 * Si MAIL_HOST está configurado en .env, usa SMTP (ideal para desarrollo local).
 * Si no, usa la función mail() nativa (ideal para producción en Bluehost).
 */
function enviarCorreo(string|array $para, string $asunto, string $cuerpoHTML, string $cuerpoTexto = '', array $adjuntos = [], string|array $cc = []): bool {
    $destinatarios = parsearListaCorreos($para);
    if (empty($destinatarios)) {
        return false;
    }
    $copias = parsearListaCorreos($cc);
    $paraTextoLog = implode(', ', $destinatarios);

    $mail = new PHPMailer(true);

    try {
        // Cargar configuración unificada desde config/mail.php si existe
        $mailConfig = [];
        $rutaConfigMail = dirname(__DIR__, 2) . '/config/mail.php';
        if (file_exists($rutaConfigMail)) {
            $mailConfig = require $rutaConfigMail;
        }

        // Configuraciones generales
        $mail->CharSet = 'UTF-8';
        $remitenteCorreo = $_ENV['MAIL_FROM_ADDRESS'] ?? $_ENV['MAIL_FROM'] ?? ($mailConfig['from']['address'] ?? 'asistente@cycsanic.com');
        $remitenteNombre = $_ENV['MAIL_FROM_NAME'] ?? $_ENV['APP_NAME'] ?? ($mailConfig['from']['name'] ?? 'CYCSA ERP');

        $mail->setFrom($remitenteCorreo, $remitenteNombre);
        $mail->Sender = $remitenteCorreo; // Parámetro -f para cPanel sendmail/Exim
        $agregadosTo = [];
        foreach ($destinatarios as $dest) {
            $mail->addAddress($dest);
            $agregadosTo[strtolower($dest)] = true;
        }
        foreach ($copias as $destCc) {
            if (!isset($agregadosTo[strtolower($destCc)])) {
                $mail->addCC($destCc);
            }
        }

        // Contenido
        $mail->isHTML(true);
        $mail->Subject = $asunto;
        $mail->Body    = $cuerpoHTML;
        if (!empty($cuerpoTexto)) {
            $mail->AltBody = $cuerpoTexto;
        }

        // Agregar archivos adjuntos
        foreach ($adjuntos as $adjunto) {
            if (isset($adjunto['contenido'])) {
                $mail->addStringAttachment($adjunto['contenido'], $adjunto['nombre'] ?? 'documento.pdf');
            } elseif (isset($adjunto['ruta']) && file_exists($adjunto['ruta'])) {
                $mail->addAttachment($adjunto['ruta'], $adjunto['nombre'] ?? '');
            }
        }

        // Configuración de transporte
        $mailHost = $_ENV['MAIL_HOST'] ?? ($mailConfig['host'] ?? '');
        $mailUser = $_ENV['MAIL_USER'] ?? ($mailConfig['username'] ?? '');
        $mailPass = $_ENV['MAIL_PASS'] ?? ($mailConfig['password'] ?? '');
        $mailPort = (int)($_ENV['MAIL_PORT'] ?? ($mailConfig['port'] ?? 587));
        $mailSecure = strtolower($_ENV['MAIL_ENCRYPTION'] ?? $_ENV['MAIL_SECURE'] ?? ($mailConfig['encryption'] ?? 'tls'));

        if (!empty($mailHost)) {
            $mail->isSMTP();
            $mail->Host       = $mailHost;
            $mail->SMTPAuth   = !empty($mailUser) && !empty($mailPass);
            if ($mail->SMTPAuth) {
                $mail->Username = $mailUser;
                $mail->Password = $mailPass;
            }
            
            if ($mailSecure === 'ssl' || $mailPort === 465) {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
                $mail->Port       = 465;
            } else {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                $mail->Port       = $mailPort > 0 ? $mailPort : 587;
            }

            // Opciones SSL permisivas para certificados de hosting compartido
            $mail->SMTPOptions = [
                'ssl' => [
                    'verify_peer' => false,
                    'verify_peer_name' => false,
                    'allow_self_signed' => true
                ]
            ];
        } else {
            // Uso de la función mail() local en servidores de hosting
            $mail->isMail();
        }

        return $mail->send();
    } catch (Exception $e) {
        $logDir = dirname(__DIR__, 2) . '/storage/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0777, true);
        }
        $logMsg = "[" . date('Y-m-d H:i:s') . "] Fallo al enviar correo a {$paraTextoLog}: " . $mail->ErrorInfo . " | Excepción: " . $e->getMessage() . "\n";
        @file_put_contents($logDir . '/mail_errors.log', $logMsg, FILE_APPEND);
        error_log($logMsg);
        return false;
    }
}

/**
 * Extrae el contenido de un archivo DOCX de Microsoft Word y lo convierte a HTML limpio
 * soportando encabezados, párrafos, tablas, negrita/cursiva/subrayado, alineación
 * y embebiendo automáticamente todas las imágenes internas como base64.
 */
/**
 * Optimiza imágenes embebidas (especialmente PNGs pesados provenientes de DOCX o adjuntos)
 * convirtiéndolas y redimensionándolas a JPEG compacto para evitar cuelgues/timeouts en Dompdf
 * (`Cpdf::addImagePng` re-codifica PNGs grandes píxel a píxel, mientras JPEG se embebe directo).
 */
function optimizarImagenParaPdfDompdf(string $imgData, string $extFallback = 'jpg', int $maxWidth = 900, int $jpegQuality = 75): string {
    $ext = strtolower(trim($extFallback));
    $mimeFallback = match($ext) {
        'png' => 'image/png',
        'webp' => 'image/webp',
        'gif' => 'image/gif',
        default => 'image/jpeg'
    };

    if ($imgData === '') {
        return '';
    }

    $info = @getimagesizefromstring($imgData);
    $mimeReal = (is_array($info) && !empty($info['mime'])) ? (string)$info['mime'] : $mimeFallback;
    $origW = is_array($info) ? (int)($info[0] ?? 0) : 0;
    $origH = is_array($info) ? (int)($info[1] ?? 0) : 0;

    // Si ya es JPEG compacto y no excede el ancho máximo, devolver directo sin recomprimir
    if ($mimeReal === 'image/jpeg' && $origW > 0 && $origW <= $maxWidth && strlen($imgData) <= 180000) {
        return 'data:image/jpeg;base64,' . base64_encode($imgData);
    }

    if (extension_loaded('gd') && function_exists('imagecreatefromstring') && $origW > 0 && $origH > 0) {
        $src = @imagecreatefromstring($imgData);
        if ($src !== false) {
            $targetW = $origW;
            $targetH = $origH;
            if ($origW > $maxWidth) {
                $targetW = $maxWidth;
                $targetH = max(1, (int)round($origH * ($maxWidth / $origW)));
            }
            $dst = @imagecreatetruecolor($targetW, $targetH);
            if ($dst !== false) {
                $white = imagecolorallocate($dst, 255, 255, 255);
                imagefill($dst, 0, 0, $white);
                if ($origW >= 2000 && $maxWidth <= 750) {
                    imagecopyresized($dst, $src, 0, 0, 0, 0, $targetW, $targetH, $origW, $origH);
                } else {
                    imagecopyresampled($dst, $src, 0, 0, 0, 0, $targetW, $targetH, $origW, $origH);
                }
                ob_start();
                @imagejpeg($dst, null, $jpegQuality);
                $jpgBytes = (string)ob_get_clean();
                imagedestroy($dst);
                imagedestroy($src);
                if ($jpgBytes !== '') {
                    return 'data:image/jpeg;base64,' . base64_encode($jpgBytes);
                }
            } else {
                imagedestroy($src);
            }
        }
    }

    return 'data:' . $mimeReal . ';base64,' . base64_encode($imgData);
}

function extraerContenidoDocxAHtml(string $rutaDocx): string {
    if (!file_exists($rutaDocx) || !is_readable($rutaDocx)) {
        return '';
    }

    // Caché en disco por archivo+tamaño+mtime para evitar re-decodificar DOCX pesados en cada vista/envío PDF
    $cacheDir = dirname(__DIR__, 2) . '/storage/cache';
    $cacheFile = null;
    $realDocx = realpath($rutaDocx) ?: $rutaDocx;
    $fSize = @filesize($rutaDocx);
    $fMtime = @filemtime($rutaDocx);
    if ($fSize !== false && $fMtime !== false) {
        $cacheKey = sha1($realDocx . '|' . $fSize . '|' . $fMtime . '|v2_optjpg');
        $cacheFile = $cacheDir . '/docx_html_' . $cacheKey . '.html';
        if (is_file($cacheFile) && is_readable($cacheFile)) {
            $cached = @file_get_contents($cacheFile);
            if ($cached !== false && $cached !== '') {
                return $cached;
            }
        }
    }

    $zip = new \ZipArchive();
    if ($zip->open($rutaDocx) !== true) {
        return '';
    }

    // 1. Mapear rId a imágenes internas desde word/_rels/document.xml.rels (optimizadas a JPEG compacto para Dompdf)
    $mediaMap = [];
    $relsXml = $zip->getFromName('word/_rels/document.xml.rels');
    if ($relsXml !== false) {
        $relsDoc = new \DOMDocument();
        @$relsDoc->loadXML($relsXml);
        $relsMedia = [];
        foreach ($relsDoc->getElementsByTagName('Relationship') as $rel) {
            $rId = $rel->getAttribute('Id');
            $target = $rel->getAttribute('Target');
            if ($rId !== '' && stripos($target, 'media/') !== false) {
                $relsMedia[$rId] = basename($target);
            }
        }
        $totalImgsDocx = count($relsMedia);
        $maxWDocx = $totalImgsDocx > 15 ? 720 : 960;
        $qualDocx = $totalImgsDocx > 15 ? 68 : 78;
        foreach ($relsMedia as $rId => $imgFilename) {
            $imgData = $zip->getFromName('word/media/' . $imgFilename);
            if ($imgData !== false && $imgData !== '') {
                $ext = strtolower(pathinfo($imgFilename, PATHINFO_EXTENSION));
                $dataUri = optimizarImagenParaPdfDompdf($imgData, $ext, $maxWDocx, $qualDocx);
                if ($dataUri !== '') {
                    $mediaMap[$rId] = $dataUri;
                }
            }
        }
    }

    // 2. Extraer y procesar word/document.xml
    $docXml = $zip->getFromName('word/document.xml');
    $zip->close();
    if ($docXml === false) {
        return '';
    }

    $doc = new \DOMDocument();
    @$doc->loadXML($docXml);
    $body = $doc->getElementsByTagName('body')->item(0);
    if (!$body) {
        return '';
    }

    $xpath = new \DOMXPath($doc);

    $procesarParrafo = function(\DOMElement $pNode) use ($mediaMap, $xpath): string {
        $pAlign = 'left';
        $pPr = $pNode->getElementsByTagName('pPr')->item(0);
        $isHeading = false;
        if ($pPr) {
            $jc = $pPr->getElementsByTagName('jc')->item(0);
            if ($jc && $jc->hasAttribute('w:val')) {
                $val = strtolower($jc->getAttribute('w:val'));
                if (in_array($val, ['center', 'right', 'both', 'justify'])) {
                    $pAlign = ($val === 'both' || $val === 'justify') ? 'justify' : $val;
                }
            }
            $pStyle = $pPr->getElementsByTagName('pStyle')->item(0);
            if ($pStyle && $pStyle->hasAttribute('w:val')) {
                $styleVal = strtolower($pStyle->getAttribute('w:val'));
                if (str_contains($styleVal, 'heading') || str_contains($styleVal, 'title') || str_contains($styleVal, 'titulo')) {
                    $isHeading = true;
                }
            }
        }

        $pHtml = '';
        $tieneContenido = false;
        $runs = $xpath->query('.//w:r', $pNode);
        $imgsEmitidasEnParrafo = [];

        foreach ($runs as $item) {
            $blips = $xpath->query('.//*[@r:embed or @r:id]', $item);
            if ($blips->length > 0) {
                foreach ($blips as $blip) {
                    $rId = $blip->getAttribute('r:embed') ?: $blip->getAttribute('r:id');
                    if (!empty($rId) && isset($mediaMap[$rId]) && !isset($imgsEmitidasEnParrafo[$rId])) {
                        $imgsEmitidasEnParrafo[$rId] = true;
                        $pHtml .= '<div style="text-align: center; margin: 6px 0;"><img src="' . $mediaMap[$rId] . '" style="max-width: 95%; max-height: 16cm; height: auto; border: 1px solid #cbd5e1;"></div>';
                        $tieneContenido = true;
                    }
                }
            }

                $rPr = $item->getElementsByTagName('rPr')->item(0);
                $isBold = false;
                $isItalic = false;
                $isUnderline = false;
                $colorHex = '';
                if ($rPr) {
                    $isBold = $rPr->getElementsByTagName('b')->length > 0;
                    $isItalic = $rPr->getElementsByTagName('i')->length > 0;
                    $isUnderline = $rPr->getElementsByTagName('u')->length > 0;
                    $colorNode = $rPr->getElementsByTagName('color')->item(0);
                    if ($colorNode && $colorNode->hasAttribute('w:val')) {
                        $c = $colorNode->getAttribute('w:val');
                        if ($c !== 'auto' && preg_match('/^[0-9A-Fa-f]{6}$/', $c)) {
                            $colorHex = '#' . $c;
                        }
                    }
                }

                $tNodes = $item->getElementsByTagName('t');
                $runText = '';
                foreach ($tNodes as $t) {
                    $runText .= $t->nodeValue;
                }
                $brNodes = $item->getElementsByTagName('br');
                if ($brNodes->length > 0) {
                    $runText .= str_repeat("\n", $brNodes->length);
                }

                if ($runText !== '') {
                    $safeText = htmlspecialchars($runText, ENT_QUOTES, 'UTF-8');
                    $safeText = nl2br($safeText);
                    $styleParts = [];
                    if (!empty($colorHex)) {
                        $styleParts[] = "color: {$colorHex}";
                    }
                    $styleAttr = !empty($styleParts) ? ' style="' . implode(';', $styleParts) . '"' : '';

                    $formatted = $safeText;
                    if ($isBold) $formatted = "<strong>{$formatted}</strong>";
                    if ($isItalic) $formatted = "<em>{$formatted}</em>";
                    if ($isUnderline) $formatted = "<u>{$formatted}</u>";
                    if ($styleAttr) $formatted = "<span{$styleAttr}>{$formatted}</span>";

                    $pHtml .= $formatted;
                    $tieneContenido = true;
                }
        }

        if (!$tieneContenido) return '';

        $tag = $isHeading ? 'h3' : 'p';
        $styleExtra = $isHeading
            ? 'margin-top: 10px; margin-bottom: 4px; color: #103487; font-size: 11px; text-align: ' . $pAlign . ';'
            : 'margin: 3px 0; text-align: ' . $pAlign . '; font-size: 9px; line-height: 1.35;';

        return "<{$tag} style=\"{$styleExtra}\">{$pHtml}</{$tag}>";
    };

    $procesarTabla = function(\DOMElement $tblNode) use ($procesarParrafo): string {
        $htmlTbl = '<table style="width: 100%; border-collapse: collapse; margin: 8px 0; font-size: 8.5px;">';
        $rows = $tblNode->getElementsByTagName('tr');
        $isFirstRow = true;
        foreach ($rows as $tr) {
            $htmlTbl .= '<tr>';
            $cells = $tr->getElementsByTagName('tc');
            foreach ($cells as $tc) {
                $cellHtml = '';
                foreach ($tc->getElementsByTagName('p') as $p) {
                    $cellHtml .= $procesarParrafo($p);
                }
                $cellTag = $isFirstRow ? 'th' : 'td';
                $cellStyle = $isFirstRow
                    ? 'border: 1px solid #cbd5e1; padding: 4px 6px; background-color: #f1f5f9; font-weight: bold; text-align: left;'
                    : 'border: 1px solid #cbd5e1; padding: 4px 6px; vertical-align: top;';
                $htmlTbl .= "<{$cellTag} style=\"{$cellStyle}\">{$cellHtml}</{$cellTag}>";
            }
            $htmlTbl .= '</tr>';
            $isFirstRow = false;
        }
        $htmlTbl .= '</table>';
        return $htmlTbl;
    };

    $htmlFinal = '';
    foreach ($body->childNodes as $child) {
        if ($child->nodeName === 'w:p') {
            $htmlFinal .= $procesarParrafo($child);
        } elseif ($child->nodeName === 'w:tbl') {
            $htmlFinal .= $procesarTabla($child);
        }
    }

    if ($cacheFile !== null && $htmlFinal !== '') {
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0775, true);
        }
        @file_put_contents($cacheFile, $htmlFinal, LOCK_EX);
    }

    return $htmlFinal;
}

/**
 * Extrae las hojas de cálculo de un archivo Excel (.xlsx / .xls) y las convierte a tablas HTML limpias.
 */
function extraerExcelAHtml(string $rutaExcel): string {
    if (!file_exists($rutaExcel) || !is_readable($rutaExcel)) {
        return '';
    }

    $cmdPython = 'python -c "import openpyxl, html, sys; wb = openpyxl.load_workbook(sys.argv[1], data_only=True); out = [];
for s in wb.sheetnames[:3]:
    ws = wb[s]
    out.append(f\'<h4 style=\"color:#103487; margin: 8px 0 3px 0; font-size: 10px;\">Hoja: {html.escape(s)}</h4>\')
    out.append(\'<table style=\"width:100%; border-collapse:collapse; margin-bottom:10px; font-size:8px;\">\')
    rows = list(ws.iter_rows(values_only=True))
    if not rows: continue
    out.append(\'<thead><tr>\')
    for cell in rows[0]:
        val = html.escape(str(cell) if cell is not None else \"\")
        out.append(f\'<th style=\"border:1px solid #cbd5e1; padding:3px 5px; background:#f1f5f9; text-align:left; font-weight:bold;\">{val}</th>\')
    out.append(\'</tr></thead><tbody>\')
    for row in rows[1:100]:
        if not any(c is not None for c in row): continue
        out.append(\'<tr>\')
        for cell in row:
            val = html.escape(str(cell) if cell is not None else \"\")
            out.append(f\'<td style=\"border:1px solid #cbd5e1; padding:3px 5px;\">{val}</td>\')
        out.append(\'</tr>\')
    out.append(\'</tbody></table>\')
print(\"\".join(out))" ' . escapeshellarg($rutaExcel);

    $salida = [];
    $retCode = 1;
    @exec($cmdPython, $salida, $retCode);
    if ($retCode === 0 && !empty($salida)) {
        return implode("\n", $salida);
    }

    return '';
}

/**
 * Convierte un archivo CSV en una tabla HTML limpia y formateada.
 */
function extraerCsvAHtml(string $rutaCsv): string {
    if (!file_exists($rutaCsv) || !is_readable($rutaCsv)) {
        return '';
    }

    $handle = @fopen($rutaCsv, 'r');
    if (!$handle) return '';

    $html = '<table style="width: 100%; border-collapse: collapse; margin: 8px 0; font-size: 8px;">';
    $first = true;
    $count = 0;
    while (($data = fgetcsv($handle, 2000, ',')) !== false && $count < 100) {
        $tag = $first ? 'th' : 'td';
        $style = $first 
            ? 'border: 1px solid #cbd5e1; padding: 3px 5px; background: #f1f5f9; font-weight: bold; text-align: left;'
            : 'border: 1px solid #cbd5e1; padding: 3px 5px;';
        $html .= '<tr>';
        foreach ($data as $cell) {
            $html .= "<{$tag} style=\"{$style}\">" . htmlspecialchars($cell, ENT_QUOTES, 'UTF-8') . "</{$tag}>";
        }
        $html .= '</tr>';
        $first = false;
        $count++;
    }
    fclose($handle);
    $html .= '</table>';
    return $html;
}

/**
 * Agrega numeración oficial "Página X de Y" en el pie de página de todas las páginas
 * generadas por Dompdf utilizando su Canvas nativo con cálculo dinámico de dimensiones
 * y tarjeta tipo badge protectora en fondo blanco de alto contraste.
 *
 * @param \Dompdf\Dompdf $dompdf Instancia de Dompdf tras ejecutar render()
 * @param string $formato Texto a mostrar, soporta {PAGE_NUM} y {PAGE_COUNT}
 * @param float $bottomMargin Distancia en puntos desde el borde inferior de la hoja
 * @param float $rightMargin Distancia en puntos desde el borde derecho de la hoja
 * @param float $tamanoFuente Tamaño de fuente en puntos (por defecto 9.0 pt)
 * @param array $color Color RGB normalizado [r, g, b] entre 0 y 1 (por defecto Azul CYCSA [0.06, 0.20, 0.53])
 * @param bool $conFondo Si es true, dibuja una pastilla/badge blanca protectora con borde
 */
function agregarNumeracionPaginasDompdf(
    \Dompdf\Dompdf $dompdf,
    string $formato = 'Página {PAGE_NUM} de {PAGE_COUNT}',
    float $bottomMargin = 26,
    float $rightMargin = 40,
    float $tamanoFuente = 9.0,
    array $color = [0.06, 0.20, 0.53],
    bool $conFondo = true
): void {
    $canvas = $dompdf->getCanvas();
    $canvas->page_script(function (int $pageNumber, int $pageCount, $canvas, $fontMetrics) use ($formato, $bottomMargin, $rightMargin, $tamanoFuente, $color, $conFondo) {
        $font = $fontMetrics->getFont('Helvetica', 'bold');
        $text = str_replace(['{PAGE_NUM}', '{PAGE_COUNT}'], [$pageNumber, $pageCount], $formato);
        $textWidth = $fontMetrics->getTextWidth($text, $font, $tamanoFuente);
        $x = $canvas->get_width() - $textWidth - $rightMargin;
        $y = $canvas->get_height() - $bottomMargin;

        if ($conFondo) {
            $padX = 8;
            $padY = 4;
            $canvas->filled_rectangle($x - $padX, $y - $padY, $textWidth + ($padX * 2), $tamanoFuente + ($padY * 2), [1, 1, 1]);
            $canvas->rectangle($x - $padX, $y - $padY, $textWidth + ($padX * 2), $tamanoFuente + ($padY * 2), [0.75, 0.80, 0.88], 0.75);
        }

        $canvas->text($x, $y, $text, $font, $tamanoFuente, $color);
    });
}

/**
 * Fusiona un archivo PDF adjunto al final del PDF binario principal generado por Dompdf
 * y aplica una numeración unificada continua ("Página X de Y") a todas las hojas resultantes
 * utilizando la biblioteca pypdf/reportlab de Python. Si ocurre algún error, retorna el PDF principal intacto.
 */
function fusionarPdfConAdjunto(string $pdfPrincipalBytes, string $rutaPdfAdjunto): string {
    if (!file_exists($rutaPdfAdjunto) || !is_readable($rutaPdfAdjunto)) {
        return $pdfPrincipalBytes;
    }

    $cacheDir = dirname(__DIR__, 2) . '/storage/cache';
    if (!is_dir($cacheDir)) {
        @mkdir($cacheDir, 0777, true);
    }

    $tempPrincipal = $cacheDir . '/quote_' . uniqid() . '.pdf';
    $tempSalida = $cacheDir . '/merged_' . uniqid() . '.pdf';

    file_put_contents($tempPrincipal, $pdfPrincipalBytes);

    $scriptPython = __DIR__ . '/fusionar_y_enumerar.py';
    if (file_exists($scriptPython)) {
        $cmdPython = 'python ' . escapeshellarg($scriptPython) . ' merge ' 
            . escapeshellarg($tempPrincipal) . ' ' . escapeshellarg($rutaPdfAdjunto) . ' ' . escapeshellarg($tempSalida);
    } else {
        $cmdPython = 'python -c "import sys; from pypdf import PdfWriter; w = PdfWriter(); w.append(sys.argv[1]); w.append(sys.argv[2]); w.write(sys.argv[3])" ' 
            . escapeshellarg($tempPrincipal) . ' ' . escapeshellarg($rutaPdfAdjunto) . ' ' . escapeshellarg($tempSalida);
    }

    $salida = [];
    $retCode = 1;
    @exec($cmdPython, $salida, $retCode);

    if ($retCode === 0 && file_exists($tempSalida) && filesize($tempSalida) > 0) {
        $mergedBytes = file_get_contents($tempSalida);
        @unlink($tempPrincipal);
        @unlink($tempSalida);
        return $mergedBytes;
    }

    @unlink($tempPrincipal);
    if (file_exists($tempSalida)) {
        @unlink($tempSalida);
    }

    return $pdfPrincipalBytes;
}

/**
 * Procesa el archivo adjunto de una cotización para incluirlo en la generación de PDF.
 * Soporta DOCX (extrayendo formato, textos e imágenes), imágenes (JPG, PNG, WEBP), texto plano y PDF.
 *
 * @param array $cotizacion
 * @param string $logoHtml
 * @return array{html: string, ruta_pdf: ?string}
 */
function procesarArchivoAdjuntoCotizacion(array $cotizacion, string $logoHtml = ''): array {
    $resultado = ['html' => '', 'ruta_pdf' => null];

    if (empty($cotizacion['archivo_adjunto'])) {
        return $resultado;
    }

    $relPath = ltrim($cotizacion['archivo_adjunto'], '/\\');
    $rutaAdjunto = dirname(__DIR__, 2) . '/publico/' . $relPath;
    if (!file_exists($rutaAdjunto)) {
        $rutaAdjunto = dirname(__DIR__, 2) . '/' . $relPath;
    }

    if (!file_exists($rutaAdjunto) || !is_file($rutaAdjunto)) {
        return $resultado;
    }

    $ext = strtolower(pathinfo($rutaAdjunto, PATHINFO_EXTENSION));
    $nombreArchivo = htmlspecialchars(basename($rutaAdjunto), ENT_QUOTES, 'UTF-8');
    $codigo = htmlspecialchars($cotizacion['codigo'] ?? '', ENT_QUOTES, 'UTF-8');
    $proyectoNombre = htmlspecialchars($cotizacion['nombre_proyecto'] ?? '', ENT_QUOTES, 'UTF-8');
    $version = (string)($cotizacion['version'] ?? 1);

    if ($ext === 'docx') {
        $contenidoDocx = extraerContenidoDocxAHtml($rutaAdjunto);
        if (!empty(trim($contenidoDocx))) {
            $resultado['html'] = "
            <div style=\"page-break-before: always;\">
                <div class=\"header-box\">
                    <table style=\"width: 100%;\">
                        <tr>
                            <td style=\"width: 48%; vertical-align: bottom;\">
                                {$logoHtml}
                                <div style=\"font-size: 8.5px; font-weight: bold; color: #1e293b; margin-bottom: 2px;\">Cód. Doc CYCSA-RG-FM-31 Documento Complementario Adjunto</div>
                                <span style=\"font-size: 7.5px; color: #64748b; font-weight: bold; text-transform: uppercase;\">Laboratorio de Ensayos y Control de Calidad</span>
                            </td>
                            <td style=\"width: 52%; text-align: right; vertical-align: bottom;\">
                                <span style=\"font-size: 13px; font-weight: bold; color: #103487; text-transform: uppercase;\">Anexo Adjunto a Cotización</span><br>
                                <span style=\"font-size: 14px; font-weight: bold; color: #1e293b;\">{$codigo}</span>
                                <span style=\"font-size: 8.5px; color: #64748b; margin-left: 8px;\">Proyecto: {$proyectoNombre} &bull; Archivo: {$nombreArchivo}</span>
                            </td>
                        </tr>
                    </table>
                </div>
                <div style=\"font-size: 8.5px; line-height: 1.4; color: #1e293b;\">
                    {$contenidoDocx}
                </div>
            </div>";
        }
    } elseif (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'])) {
        $imgData = @file_get_contents($rutaAdjunto);
        if ($imgData !== false) {
            $b64 = optimizarImagenParaPdfDompdf($imgData, $ext, 1000, 80);
            $resultado['html'] = "
            <div style=\"page-break-before: always;\">
                <div class=\"header-box\">
                    <table style=\"width: 100%;\">
                        <tr>
                            <td style=\"width: 48%; vertical-align: bottom;\">
                                {$logoHtml}
                                <div style=\"font-size: 8.5px; font-weight: bold; color: #1e293b; margin-bottom: 2px;\">Cód. Doc CYCSA-RG-FM-31 Documento Complementario Adjunto</div>
                                <span style=\"font-size: 7.5px; color: #64748b; font-weight: bold; text-transform: uppercase;\">Laboratorio de Ensayos y Control de Calidad</span>
                            </td>
                            <td style=\"width: 52%; text-align: right; vertical-align: bottom;\">
                                <span style=\"font-size: 13px; font-weight: bold; color: #103487; text-transform: uppercase;\">Anexo Gráfico Adjunto</span><br>
                                <span style=\"font-size: 14px; font-weight: bold; color: #1e293b;\">{$codigo}</span>
                                <span style=\"font-size: 8.5px; color: #64748b; margin-left: 8px;\">Proyecto: {$proyectoNombre} &bull; Archivo: {$nombreArchivo}</span>
                            </td>
                        </tr>
                    </table>
                </div>
                <div style=\"text-align: center; margin-top: 15px;\">
                    <img src=\"{$b64}\" style=\"max-width: 100%; max-height: 22cm; height: auto; border: 1px solid #cbd5e1; border-radius: 4px;\">
                </div>
            </div>";
        }
    } elseif ($ext === 'pdf') {
        $resultado['ruta_pdf'] = $rutaAdjunto;
    } elseif ($ext === 'xlsx' || $ext === 'xls') {
        $htmlExcel = extraerExcelAHtml($rutaAdjunto);
        if (!empty($htmlExcel)) {
            $resultado['html'] = "
            <div style=\"page-break-before: always;\">
                <div class=\"header-box\">
                    <table style=\"width: 100%;\">
                        <tr>
                            <td style=\"width: 48%; vertical-align: bottom;\">
                                {$logoHtml}
                                <div style=\"font-size: 8.5px; font-weight: bold; color: #1e293b; margin-bottom: 2px;\">Cód. Doc CYCSA-RG-FM-31 Documento Complementario Adjunto</div>
                                <span style=\"font-size: 7.5px; color: #64748b; font-weight: bold; text-transform: uppercase;\">Laboratorio de Ensayos y Control de Calidad</span>
                            </td>
                            <td style=\"width: 52%; text-align: right; vertical-align: bottom;\">
                                <span style=\"font-size: 13px; font-weight: bold; color: #103487; text-transform: uppercase;\">Anexo Hoja de Cálculo Adjunta</span><br>
                                <span style=\"font-size: 14px; font-weight: bold; color: #1e293b;\">{$codigo}</span>
                                <span style=\"font-size: 8.5px; color: #64748b; margin-left: 8px;\">Proyecto: {$proyectoNombre} &bull; Archivo: {$nombreArchivo}</span>
                            </td>
                        </tr>
                    </table>
                </div>
                <div style=\"font-size: 8.5px; line-height: 1.4; color: #1e293b;\">
                    {$htmlExcel}
                </div>
            </div>";
        }
    } elseif ($ext === 'csv') {
        $htmlCsv = extraerCsvAHtml($rutaAdjunto);
        if (!empty($htmlCsv)) {
            $resultado['html'] = "
            <div style=\"page-break-before: always;\">
                <div class=\"header-box\">
                    <table style=\"width: 100%;\">
                        <tr>
                            <td style=\"width: 48%; vertical-align: bottom;\">
                                {$logoHtml}
                                <div style=\"font-size: 8.5px; font-weight: bold; color: #1e293b; margin-bottom: 2px;\">Cód. Doc CYCSA-RG-FM-31 Documento Complementario Adjunto</div>
                                <span style=\"font-size: 7.5px; color: #64748b; font-weight: bold; text-transform: uppercase;\">Laboratorio de Ensayos y Control de Calidad</span>
                            </td>
                            <td style=\"width: 52%; text-align: right; vertical-align: bottom;\">
                                <span style=\"font-size: 13px; font-weight: bold; color: #103487; text-transform: uppercase;\">Anexo de Datos CSV Adjunto</span><br>
                                <span style=\"font-size: 14px; font-weight: bold; color: #1e293b;\">{$codigo}</span>
                                <span style=\"font-size: 8.5px; color: #64748b; margin-left: 8px;\">Proyecto: {$proyectoNombre} &bull; Archivo: {$nombreArchivo}</span>
                            </td>
                        </tr>
                    </table>
                </div>
                <div style=\"font-size: 8.5px; line-height: 1.4; color: #1e293b;\">
                    {$htmlCsv}
                </div>
            </div>";
        }
    } elseif ($ext === 'txt') {
        $txtData = @file_get_contents($rutaAdjunto);
        if ($txtData !== false) {
            $safeTxt = htmlspecialchars($txtData, ENT_QUOTES, 'UTF-8');
            $resultado['html'] = "
            <div style=\"page-break-before: always;\">
                <div class=\"header-box\">
                    <table style=\"width: 100%;\">
                        <tr>
                            <td style=\"width: 48%; vertical-align: bottom;\">
                                {$logoHtml}
                                <div style=\"font-size: 8.5px; font-weight: bold; color: #1e293b; margin-bottom: 2px;\">Cód. Doc CYCSA-RG-FM-31 Documento Complementario Adjunto</div>
                                <span style=\"font-size: 7.5px; color: #64748b; font-weight: bold; text-transform: uppercase;\">Laboratorio de Ensayos y Control de Calidad</span>
                            </td>
                            <td style=\"width: 52%; text-align: right; vertical-align: bottom;\">
                                <span style=\"font-size: 13px; font-weight: bold; color: #103487; text-transform: uppercase;\">Anexo de Texto Adjunto</span><br>
                                <span style=\"font-size: 14px; font-weight: bold; color: #1e293b;\">{$codigo}</span>
                                <span style=\"font-size: 8.5px; color: #64748b; margin-left: 8px;\">Proyecto: {$proyectoNombre} &bull; Archivo: {$nombreArchivo}</span>
                            </td>
                        </tr>
                    </table>
                </div>
                <pre style=\"font-family: monospace; font-size: 8.5px; line-height: 1.4; color: #1e293b; white-space: pre-wrap; background: #f8fafc; border: 1px solid #cbd5e1; padding: 10px; border-radius: 4px;\">{$safeTxt}</pre>
            </div>";
        }
    }

    // Fallback universal: Si el archivo no es un PDF y no generó HTML visual directo,
    // generar la Hoja Oficial de Constancia de Documento Digital Adjunto
    if (empty($resultado['html']) && empty($resultado['ruta_pdf'])) {
        $tamano = filesize($rutaAdjunto);
        $tamanoFormateado = $tamano >= 1048576 
            ? number_format($tamano / 1048576, 2) . ' MB' 
            : number_format($tamano / 1024, 1) . ' KB';
        $sha256 = hash_file('sha256', $rutaAdjunto);

        $resultado['html'] = "
        <div style=\"page-break-before: always;\">
            <div class=\"header-box\">
                <table style=\"width: 100%;\">
                    <tr>
                        <td style=\"width: 48%; vertical-align: bottom;\">
                            {$logoHtml}
                            <div style=\"font-size: 8.5px; font-weight: bold; color: #1e293b; margin-bottom: 2px;\">Cód. Doc CYCSA-RG-FM-31 Documento Complementario Adjunto</div>
                            <span style=\"font-size: 7.5px; color: #64748b; font-weight: bold; text-transform: uppercase;\">Laboratorio de Ensayos y Control de Calidad</span>
                        </td>
                        <td style=\"width: 52%; text-align: right; vertical-align: bottom;\">
                            <span style=\"font-size: 13px; font-weight: bold; color: #103487; text-transform: uppercase;\">Constancia de Documento Adjunto</span><br>
                            <span style=\"font-size: 14px; font-weight: bold; color: #1e293b;\">{$codigo}</span>
                            <span style=\"font-size: 8.5px; color: #64748b; margin-left: 8px;\">Proyecto: {$proyectoNombre}</span>
                        </td>
                    </tr>
                </table>
            </div>

            <div style=\"background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 6px; padding: 16px; margin-top: 15px;\">
                <table style=\"width: 100%; border-collapse: collapse; font-size: 9px;\">
                    <tr>
                        <td style=\"padding: 6px; color: #64748b; width: 32%; border-bottom: 1px solid #e2e8f0;\">Nombre del Documento:</td>
                        <td style=\"padding: 6px; font-weight: bold; color: #0f172a; border-bottom: 1px solid #e2e8f0;\">{$nombreArchivo}</td>
                    </tr>
                    <tr>
                        <td style=\"padding: 6px; color: #64748b; border-bottom: 1px solid #e2e8f0;\">Formato / Tipo de Archivo:</td>
                        <td style=\"padding: 6px; font-weight: bold; text-transform: uppercase; color: #1e40af; border-bottom: 1px solid #e2e8f0;\">.{$ext}</td>
                    </tr>
                    <tr>
                        <td style=\"padding: 6px; color: #64748b; border-bottom: 1px solid #e2e8f0;\">Tamaño en Disco:</td>
                        <td style=\"padding: 6px; color: #334155; border-bottom: 1px solid #e2e8f0;\">{$tamanoFormateado}</td>
                    </tr>
                    <tr>
                        <td style=\"padding: 6px; color: #64748b; border-bottom: 1px solid #e2e8f0;\">Huella Digital (SHA-256):</td>
                        <td style=\"padding: 6px; font-family: monospace; font-size: 7.5px; color: #475569; border-bottom: 1px solid #e2e8f0;\">{$sha256}</td>
                    </tr>
                    <tr>
                        <td style=\"padding: 6px; color: #64748b;\">Estado de Custodia:</td>
                        <td style=\"padding: 6px; color: #16a34a; font-weight: bold;\">&bull; Resguardado y Vinculado en Expediente Digital CYCSA</td>
                    </tr>
                </table>
                <div style=\"margin-top: 16px; font-size: 8px; color: #475569; line-height: 1.4; border-top: 1px dashed #cbd5e1; padding-top: 10px;\">
                    <strong>Nota de Validez Oficial:</strong> El archivo complementario arriba acreditado ha sido adjuntado de manera formal por el personal técnico a la presente cotización comercial. El archivo fuente reposa íntegro e inalterable en los servidores del sistema ERP & LIMS para auditorías, verificación y trazabilidad de calidad.
                </div>
            </div>
        </div>";
    }

    return $resultado;
}

/**
 * Escapa una descripción de ítem de cotización y conserva los saltos de línea.
 * No recorta ni sustituye el cuerpo por elipsis.
 */
function htmlDescripcionCotizacionMultilinea(?string $texto): string {
    $texto = (string)($texto ?? '');
    if ($texto === '') {
        return '';
    }
    return nl2br(htmlspecialchars($texto, ENT_QUOTES, 'UTF-8'), false);
}

/**
 * Genera el contenido binario de una cotización en formato PDF usando Dompdf.
 */
function generarCotizacionPDF(array $cotizacion, array $detalles): string {
    if (function_exists('set_time_limit')) {
        @set_time_limit(120);
    }
    @ini_set('memory_limit', '512M');

    $options = new Options();
    $options->set('isHtml5ParserEnabled', true);
    $options->set('isRemoteEnabled', false);
    $options->set('tempDir', dirname(__DIR__, 2) . '/storage/cache');
    $options->set('fontCache', dirname(__DIR__, 2) . '/storage/cache');
    $dompdf = new Dompdf($options);

    $logoPath = dirname(__DIR__, 2) . '/publico/img/logo_cycsa_completo.png';
    if (!is_file($logoPath)) {
        $logoPath = dirname(__DIR__, 2) . '/publico/img/logo_cycsa.jpg';
    }
    $logoBase64 = '';
    if (file_exists($logoPath)) {
        $infoLp = @getimagesize($logoPath);
        $mimeLp = (is_array($infoLp) && !empty($infoLp['mime'])) ? (string)$infoLp['mime'] : 'image/png';
        $logoBase64 = 'data:' . $mimeLp . ';base64,' . base64_encode(file_get_contents($logoPath));
    }

    $bgPath = dirname(__DIR__, 2) . '/publico/img/hoja_vertical.jpg';
    $bgBase64 = '';
    if (file_exists($bgPath)) {
        $bgBase64 = 'data:image/jpeg;base64,' . base64_encode(file_get_contents($bgPath));
    }

    $qrPath = dirname(__DIR__, 2) . '/publico/img/qr_terminos.png';
    $qrBase64 = '';
    if (file_exists($qrPath)) {
        $qrBase64 = 'data:image/png;base64,' . base64_encode(file_get_contents($qrPath));
    }

    $logoHtml = '';
    if (!extension_loaded('gd') || empty($bgBase64)) {
        if (!empty($logoBase64)) {
            $logoHtml = '<img src="' . $logoBase64 . '" style="height: 38px; margin-bottom: 4px;"><br>';
        } else {
            $logoHtml = '<span style="font-size: 24px; font-weight: bold; color: #103487;">CYCSA</span><br>';
        }
        $logoHtml .= '
            <span style="font-size: 8px; color: #64748b; text-transform: uppercase; letter-spacing: 0.5px; font-weight: bold; display: block; margin-bottom: 2px;">Laboratorio de Ensayos y Control de Calidad</span>
            <span style="font-size: 7.5px; color: #64748b; line-height: 1.2;">
                Km 83.5 Carretera León-Managua, León, Nicaragua<br>
                Teléfono: +505 2244-1234 | Correo: info@cycsalabs.com
            </span>';
    }

    $bodyStyle = "margin: 0; padding: 0;";
    $pageMarginTop = "1.5cm";
    $pageMarginBottom = "1.5cm";
    $pageMarginLeft = "1.5cm";
    $pageMarginRight = "1.5cm";
    $fondoHtml = "";

    if (!empty($bgBase64)) {
        $pageMarginTop = "4.6cm";
        $pageMarginBottom = "3.4cm";
        $pageMarginLeft = "1.8cm";
        $pageMarginRight = "1.8cm";
        $fondoHtml = "<div class=\"hoja-fondo\"><img src=\"{$bgBase64}\" style=\"width: 100%; height: 100%;\"></div>";
    }

    $fecha = date('d/m/Y', strtotime($cotizacion['fecha_creacion']));
    $simboloMoneda = ((int)($cotizacion['tipo_moneda'] ?? 1) === 2) ? '$' : 'C$';
    $subtotal = number_format($cotizacion['subtotal'], 2, '.', ',');
    $impuesto = number_format($cotizacion['impuesto'], 2, '.', ',');
    $total = number_format($cotizacion['total'], 2, '.', ',');

    $descuentoMonto = (float)($cotizacion['descuento'] ?? 0);
    $descuentoHtml = '';
    $netoMonto = (float)$cotizacion['subtotal'] - $descuentoMonto;
    $neto = number_format($netoMonto, 2, '.', ',');
    if ($descuentoMonto > 0) {
        $descuentoVal = number_format($descuentoMonto, 2, '.', ',');
        $descuentoHtml = "
        <tr>
            <td style=\"text-align: right; color: #dc2626; padding: 3px 6px; font-size: 9px;\">Descuento:</td>
            <td style=\"text-align: right; font-weight: bold; color: #dc2626; padding: 3px 6px; font-size: 9px;\">- {$simboloMoneda} {$descuentoVal}</td>
        </tr>
        <tr>
            <td style=\"text-align: right; color: #64748b; padding: 3px 6px; font-size: 9px;\">Sub-total:</td>
            <td style=\"text-align: right; font-weight: bold; padding: 3px 6px; font-size: 9px;\">{$simboloMoneda} {$neto}</td>
        </tr>";
    }

    $ivaLabel = "Impuesto (15%):";
    if (isset($cotizacion['exonerado']) && (int)$cotizacion['exonerado'] === 1) {
        $exNo = !empty($cotizacion['exoneracion_no']) ? " (No. " . htmlspecialchars($cotizacion['exoneracion_no'], ENT_QUOTES, 'UTF-8') . ")" : "";
        $ivaLabel = "Impuesto Exonerado{$exNo}:";
    }

    $rowsHtml = '';
    foreach ($detalles as $index => $det) {
        $numLinea = $index + 1;
        $descPlano = (string)($det['descripcion_ensayo'] ?? ($det['ensayo_nombre'] ?? 'Servicio de Ensayo'));
        $desc = htmlDescripcionCotizacionMultilinea($descPlano);
        $descComercial = htmlspecialchars($det['nombre_comercial'] ?? '', ENT_QUOTES, 'UTF-8');
        $descAdicional = htmlDescripcionCotizacionMultilinea($det['descripcion_adicional'] ?? '');
        
        $descHtml = "<strong style=\"word-wrap:break-word; overflow-wrap:break-word; white-space:normal;\">{$desc}</strong>";
        if (!empty($descComercial) && $descComercial !== htmlspecialchars($descPlano, ENT_QUOTES, 'UTF-8')) {
            $descHtml .= "<br><span style=\"color: #64748b; font-size: 8px;\">Comercial: {$descComercial}</span>";
        }
        if ($descAdicional !== '') {
            $descHtml .= "<div style=\"margin-top:3px; color:#334155; font-size:8px; line-height:1.35; font-weight:normal; word-wrap:break-word; overflow-wrap:break-word; white-space:normal;\">{$descAdicional}</div>";
        }

        $condiciones = nl2br(htmlspecialchars($det['condiciones_muestra'] ?? '', ENT_QUOTES, 'UTF-8'));
        $condHtml = !empty($condiciones) 
            ? "<div style=\"background: transparent; border: 1px solid #cbd5e1; padding: 2px 4px; border-radius: 2px; color: #78350f; white-space: pre-wrap; line-height: 1.35;\">{$condiciones}</div>"
            : '<span style="color: #94a3b8; font-style: italic;">Estándar</span>';

        $procedimientoText = htmlspecialchars($det['procedimiento'] ?? ($det['norma_astm'] ?? 'Norma ASTM'), ENT_QUOTES, 'UTF-8');
        $unidadText = htmlspecialchars($det['unidad_medida'] ?? 'Ensayo', ENT_QUOTES, 'UTF-8');
        $cant = number_format($det['cantidad'], 0);
        $precio = number_format($det['precio_unitario'], 2, '.', ',');
        $sub = number_format($det['subtotal'], 2, '.', ',');

        $rowsHtml .= "
        <tr>
            <td style=\"border: 1px solid #cbd5e1; padding: 4px 3px; font-size: 8.5px; text-align: center; font-weight: bold; color: #0f172a;\">{$numLinea}</td>
            <td style=\"border: 1px solid #cbd5e1; padding: 4px 5px; font-size: 8.5px; vertical-align: top; word-wrap: break-word; overflow-wrap: break-word; white-space: normal;\">{$descHtml}</td>
            <td style=\"border: 1px solid #cbd5e1; padding: 4px 5px; font-size: 8px; vertical-align: top;\">{$condHtml}</td>
            <td style=\"border: 1px solid #cbd5e1; padding: 4px 5px; font-size: 8px; font-family: monospace; color: #1e40af; font-weight: bold; vertical-align: top;\">{$procedimientoText}</td>
            <td style=\"border: 1px solid #cbd5e1; padding: 4px 3px; font-size: 8px; text-align: center; color: #334155; vertical-align: top;\">{$unidadText}</td>
            <td style=\"border: 1px solid #cbd5e1; padding: 4px 3px; font-size: 8.5px; text-align: center; font-weight: bold; vertical-align: top;\">{$cant}</td>
            <td style=\"border: 1px solid #cbd5e1; padding: 4px 5px; font-size: 8.5px; text-align: right; color: #334155; vertical-align: top;\">{$simboloMoneda} {$precio}</td>
            <td style=\"border: 1px solid #cbd5e1; padding: 4px 5px; font-size: 8.5px; text-align: right; font-weight: bold; color: #0f172a; vertical-align: top;\">{$simboloMoneda} {$sub}</td>
        </tr>";
    }

    $configNotas = json_decode($cotizacion['configuracion_notas'] ?? '', true) ?: [];

    // Resolver autorizador del descuento para la Política de Descuentos (Inciso 6.7 e)
    $autorizadorDesc = !empty($configNotas['descuento_autorizado_por']) 
        ? trim((string)$configNotas['descuento_autorizado_por']) 
        : '';
    if (empty($autorizadorDesc)) {
        $montoDescVal = (float)($cotizacion['descuento'] ?? 0);
        $subtotalVal = (float)($cotizacion['subtotal'] ?? 0);
        $pctVal = ($subtotalVal > 0) ? ($montoDescVal / $subtotalVal) * 100 : 0;
        if ($pctVal > 10) {
            $autorizadorDesc = 'Gerencia General';
        } elseif ($pctVal > 5) {
            $autorizadorDesc = 'Gerencia Administrativa';
        } else {
            $autorizadorDesc = 'Política Comercial (Automático)';
        }
    }
    if ($autorizadorDesc === 'Otro' && !empty($configNotas['descuento_autorizado_otro'])) {
        $autorizadorDesc = trim((string)$configNotas['descuento_autorizado_otro']);
    }
    $autorizadorHtml = htmlspecialchars($autorizadorDesc, ENT_QUOTES, 'UTF-8');

    $notasDisponibles = [
        'digital_pdf' => '<strong>Entrega Digital:</strong> Los informes de ensayo se entregan únicamente en formato digital (.PDF). Serán enviados al correo del contacto designado por el cliente.',
        'no_movilizacion' => '<strong>Movilización:</strong> No incluye movilización por traslado de muestras.',
        'entrega_laboratorio' => '<strong>Lugar de Entrega:</strong> Cliente toma las muestras y las entrega en Laboratorio CYCSA ubicado Km 83.5 Carretera León Managua.',
        'politica_descuento' => "<strong>Política de Descuento (Inciso 6.7 e):</strong> El descuento aplicado en la presente cotización cuenta con la debida aprobación y ha sido formalmente autorizado por: <strong>{$autorizadorHtml}</strong>.",
        'concreto' => '<strong>Muestreo de Concreto (Cilindros):</strong> El cliente deberá entregar los cilindros de concreto debidamente identificados (Nombre, Ubicación, Resistencia, Revenimiento) y de dimensiones estándar CYCSA-PE-07 (4"x8" o 6"x12").',
        'laboratorio_lleno' => '<strong>Condición de Tiempos:</strong> Los tiempos de entrega aplican a partir del ingreso de las muestras. La disponibilidad deberá ser consultada al momento de la entrega debido a variaciones en la carga del laboratorio.',
        'trae_muestra' => '<strong>Entrega de Muestras:</strong> El cliente traerá las muestras a las instalaciones del Laboratorio CYCSA Km 83.5 Carretera León-Managua.',
        'minimo_muestreo' => '<strong>Programación de Muestreo:</strong> Se requiere un cargo mínimo de C$ 4,400.00 más movilización para programar muestreos. Programación con un mínimo de 2 días hábiles de anticipación.'
    ];

    // Si se aplicó descuento y la nota de política no fue expresamente desactivada, activarla
    if (!empty($configNotas['politica_descuento']) || ((float)($cotizacion['descuento'] ?? 0) > 0 && (!isset($configNotas['politica_descuento']) || (string)$configNotas['politica_descuento'] === '1'))) {
        $configNotas['politica_descuento'] = 1;
    }

    // Si no hay configuración de notas guardada, activar las 3 notas estándar por defecto
    if (empty($configNotas) || (count($configNotas) === 1 && isset($configNotas['politica_descuento']))) {
        $configNotas['digital_pdf'] = 1;
        $configNotas['no_movilizacion'] = 1;
        $configNotas['entrega_laboratorio'] = 1;
    }

    $htmlNotas = '';
    foreach ($configNotas as $clave => $seleccionada) {
        if ($seleccionada && isset($notasDisponibles[$clave])) {
            $htmlNotas .= "<li style=\"margin-bottom: 3px;\">{$notasDisponibles[$clave]}</li>";
        }
    }

    $notasSeccion = '';
    if (!empty($htmlNotas)) {
        $notasSeccion = "
        <div class=\"no-split\" style=\"margin-top: 6px; margin-bottom: 6px;\">
            <div style=\"background-color: #1F4E79; color: #ffffff; padding: 2.5px 6px; font-weight: bold; font-size: 8px; text-transform: uppercase; margin-bottom: 4px; border-radius: 2px; letter-spacing: 0.5px;\">
                Notas y condiciones de la cotización
            </div>
            <ul style=\"margin: 0; padding-left: 14px; font-size: 8px; color: #475569; line-height: 1.35;\">
                {$htmlNotas}
            </ul>
        </div>";
    }

    $contactosRaw = $cotizacion['contactos'] ?? '';
    $contactosHtml = '';
    if (!empty($contactosRaw)) {
        $lineas = explode("\n", $contactosRaw);
        $lineasHtml = '';
        foreach ($lineas as $linea) {
            $linea = trim($linea);
            if ($linea !== '') {
                $lineasHtml .= htmlspecialchars($linea, ENT_QUOTES, 'UTF-8') . '<br>';
            }
        }
        $contactosHtml = "
        <div class=\"no-split\" style=\"margin-top: 8px; margin-bottom: 8px;\">
            <strong style=\"color: #103487; font-size: 8.5px; text-transform: uppercase; display: block; border-bottom: 1px solid #e2e8f0; padding-bottom: 2px; margin-bottom: 3px;\">Contactos de Seguimiento</strong>
            <div style=\"font-size: 8px; color: #475569; line-height: 1.3;\">
                {$lineasHtml}
            </div>
        </div>";
    }

    $clienteNombre = htmlspecialchars($cotizacion['cliente_informe_nombre'] ?? $cotizacion['cliente_nombre'] ?? '', ENT_QUOTES, 'UTF-8');
    $clienteRuc = htmlspecialchars($cotizacion['cliente_ruc'] ?? 'N/A', ENT_QUOTES, 'UTF-8');
    $atencionA = htmlspecialchars($cotizacion['atencion_a'] ?? 'N/A', ENT_QUOTES, 'UTF-8');
    $proyectoNombre = htmlspecialchars($cotizacion['nombre_proyecto'] ?? '', ENT_QUOTES, 'UTF-8');
    $proyectoDireccion = htmlspecialchars($cotizacion['direccion_proyecto'] ?? 'N/A', ENT_QUOTES, 'UTF-8');
    $prioridad = htmlspecialchars($cotizacion['prioridad'] ?? 'Normal', ENT_QUOTES, 'UTF-8');
    $codigo = htmlspecialchars($cotizacion['codigo'] ?? '', ENT_QUOTES, 'UTF-8');
    $rawVersion = (int)($cotizacion['version'] ?? 1);
    $version = (string)($rawVersion > 0 ? $rawVersion : 1);
    $condicionPago = htmlspecialchars($cotizacion['condicion_pago'] ?? '', ENT_QUOTES, 'UTF-8');
    $tiempoEntrega = htmlspecialchars($cotizacion['tiempo_entrega'] ?? '', ENT_QUOTES, 'UTF-8');
    $vigenciaOferta = htmlspecialchars($cotizacion['vigencia_oferta'] ?? '', ENT_QUOTES, 'UTF-8');
    $creadorNombre = htmlspecialchars($cotizacion['creador_nombre'] ?? 'Asesor Comercial', ENT_QUOTES, 'UTF-8');
    $clienteEmail = htmlspecialchars($cotizacion['cliente_email'] ?? ($cotizacion['email'] ?? 'admon@cycsanic.com'), ENT_QUOTES, 'UTF-8');
    $clienteTel = htmlspecialchars($cotizacion['cliente_tel'] ?? ($cotizacion['telefono'] ?? '(505) 8209-6275'), ENT_QUOTES, 'UTF-8');

    // Procesar Anexo Técnico (Garantiza formatos oficiales CYCSA-RG-FM-31 y Anexo de Alcance del Servicio Mensual sobre hoja membretada)
    $anexoTecnicoSeccion = '';
    $anexoContenidoPdf = class_exists(\Cycsa\Modulos\Cotizaciones\Servicios\AnexoServicioMensualServicio::class)
        ? \Cycsa\Modulos\Cotizaciones\Servicios\AnexoServicioMensualServicio::renderDesdeCotizacion($cotizacion, true)
        : ((!empty($cotizacion['incluir_anexo_tecnico']) && !empty(trim((string)($cotizacion['anexo_tecnico'] ?? '')))) ? trim((string)$cotizacion['anexo_tecnico']) : '');
    if ($anexoContenidoPdf !== '') {
        $esAnxPuntualPdf = class_exists(\Cycsa\Modulos\Cotizaciones\Servicios\AnexoServicioMensualServicio::class)
            && (\Cycsa\Modulos\Cotizaciones\Servicios\AnexoServicioMensualServicio::esAnexoPuntualJson($cotizacion['anexo_tecnico'] ?? null)
                || (empty($cotizacion['es_mensual']) && \Cycsa\Modulos\Cotizaciones\Servicios\AnexoServicioMensualServicio::esAnexoMensualJson($cotizacion['anexo_tecnico'] ?? null)));
        $esAnxMensualPdf = !$esAnxPuntualPdf && class_exists(\Cycsa\Modulos\Cotizaciones\Servicios\AnexoServicioMensualServicio::class)
            && (\Cycsa\Modulos\Cotizaciones\Servicios\AnexoServicioMensualServicio::esAnexoMensualJson($cotizacion['anexo_tecnico'] ?? null)
                || (!empty($cotizacion['es_mensual']) && (int)$cotizacion['es_mensual'] === 1));
        $tituloAnexoPdf = $esAnxPuntualPdf
            ? 'Anexo Técnico – Alcance Puntual'
            : ($esAnxMensualPdf ? 'Anexo Técnico – Alcance Mensual' : 'Anexo Técnico Oficial');
        $anexoTecnicoSeccion = "
        <div style=\"page-break-before: always; background: transparent;\">
            <div style=\"margin-bottom: 6px; padding-bottom: 4px; border-bottom: 1.5px solid #1F3864; font-size: 8.2px; color: #334155;\">
                <table style=\"width: 100%; border-collapse: collapse; background: transparent;\">
                    <tr>
                        <td style=\"border: none; padding: 0; font-weight: bold; color: #1F3864;\">Cód. Doc CYCSA-RG-FM-31 V2R2 &bull; {$tituloAnexoPdf}</td>
                        <td style=\"border: none; padding: 0; text-align: right;\"><strong>{$codigo}</strong> &bull; Proyecto: {$proyectoNombre} &bull; v{$version}</td>
                    </tr>
                </table>
            </div>

            <div style=\"font-size: 8.4px; line-height: 1.4; color: #1e293b; background: transparent;\">
                {$anexoContenidoPdf}
            </div>
        </div>";
    }

    // Procesar Documento Adjunto (DOCX, Imagen, PDF, TXT, etc.)
    $infoAdjunto = procesarArchivoAdjuntoCotizacion($cotizacion, $logoHtml);
    $anexoAdjuntoSeccion = $infoAdjunto['html'];
    $rutaPdfAdjuntoFusionar = $infoAdjunto['ruta_pdf'];

    $rgFm31Css = \Cycsa\Modulos\Cotizaciones\Servicios\DocumentoCotizacionRgFm31Servicio::renderEstilos(true);
    $rgFm31Cuerpo = \Cycsa\Modulos\Cotizaciones\Servicios\DocumentoCotizacionRgFm31Servicio::renderCuerpo($cotizacion, $detalles, true, $qrBase64 ?: null);

    $html = "
    <!DOCTYPE html>
    <html lang=\"es\">
    <head>
        <meta charset=\"UTF-8\">
        <style>
            @page {
                size: letter portrait;
                margin: 9mm 11mm 14mm 11mm;
            }
            body {
                font-family: 'DejaVu Sans', Helvetica, Arial, sans-serif;
                color: #111827;
                line-height: 1.32;
                font-size: 9px;
                margin: 0;
                padding: 0;
                background: #ffffff;
            }
            {$rgFm31Css}
            .no-split {
                page-break-inside: avoid;
            }
            h3, h4 {
                page-break-after: avoid;
                page-break-inside: avoid;
            }
            ul, ol {
                page-break-inside: auto;
            }
            li {
                page-break-inside: avoid;
            }
        </style>
    </head>
    <body>
        {$rgFm31Cuerpo}

        <!-- Technical Annex (if included) -->
        {$anexoTecnicoSeccion}

        <!-- Attached Document Annex (if uploaded) -->
        {$anexoAdjuntoSeccion}
    </body>
    </html>";

    $dompdf->loadHtml($html);
    $dompdf->setPaper('letter', 'portrait');
    $dompdf->render();

    $tienePdfAdjuntoParaFusionar = !empty($rutaPdfAdjuntoFusionar) && file_exists($rutaPdfAdjuntoFusionar);
    if (!$tienePdfAdjuntoParaFusionar) {
        agregarNumeracionPaginasDompdf($dompdf, 'Página {PAGE_NUM} de {PAGE_COUNT}', 20, 34, 8.0, [0.12, 0.22, 0.39], true);
    }

    $pdfSalida = $dompdf->output();

    if ($tienePdfAdjuntoParaFusionar) {
        $pdfFusionado = fusionarPdfConAdjunto($pdfSalida, $rutaPdfAdjuntoFusionar);
        if ($pdfFusionado !== $pdfSalida) {
            $pdfSalida = $pdfFusionado;
        } else {
            agregarNumeracionPaginasDompdf($dompdf, 'Página {PAGE_NUM} de {PAGE_COUNT}', 20, 34, 8.0, [0.12, 0.22, 0.39], true);
            $pdfSalida = $dompdf->output();
        }
    }

    return $pdfSalida;
}

/**
 * Verifica si el usuario logueado tiene permiso para acceder a un módulo o realizar una acción.
 */
function tienePermiso(string $modulo, string $accion = 'ver'): bool {
    if (!isset($_SESSION['usuario_rol'])) {
        return false;
    }
    
    // Administrador (Rol 1) siempre tiene acceso total a todos los módulos y acciones
    if ((int)$_SESSION['usuario_rol'] === 1) {
        return true;
    }
    
    // Gestión de usuarios del sistema es estrictamente para Administradores
    if ($modulo === 'usuarios') {
        return false;
    }
    
    $permisos = $_SESSION['usuario_permisos'] ?? [];
    if (is_string($permisos)) {
        $permisos = json_decode($permisos, true);
    }
    if (!is_array($permisos)) {
        return false;
    }

    // 1. Verificación directa del módulo y acción
    if (isset($permisos[$modulo][$accion]) && ($permisos[$modulo][$accion] == 1 || $permisos[$modulo][$accion] === true)) {
        return true;
    }

    // 2. Si la acción consultada es 'ver', cualquier privilegio activo en dicho módulo concede visibilidad del mismo
    if ($accion === 'ver' && isset($permisos[$modulo]) && is_array($permisos[$modulo])) {
        foreach ($permisos[$modulo] as $val) {
            if ($val == 1 || $val === true) {
                return true;
            }
        }
    }

    // 3. Equivalencias operativas para acciones de captura, registro y modificación
    if (in_array($accion, ['crear', 'editar', 'actualizar', 'guardar'], true)) {
        if (!empty($permisos[$modulo]['crear_editar'])) {
            return true;
        }
    }
    if ($accion === 'crear_editar') {
        if (!empty($permisos[$modulo]['crear']) || !empty($permisos[$modulo]['editar'])) {
            return true;
        }
    }

    // 4. Equivalencias para dictámenes y aprobaciones técnicas
    if (in_array($accion, ['evaluar', 'aprobar'], true)) {
        if (!empty($permisos[$modulo]['aprobar']) || !empty($permisos[$modulo]['crear_editar'])) {
            return true;
        }
    }

    // 5. Mapeo controlado de alias y sub-módulos para retrocompatibilidad comercial y operativa
    $aliasModulo = [
        'ordenes_servicio' => ['cotizaciones'],
        'ventas'           => ['cotizaciones'],
        'recepcion'        => ['ordenes_servicio', 'operaciones'],
        'control_calidad'  => ['laboratorio'],
        'equipos_bodegas'  => ['laboratorio'],
        'rrhh'             => ['nomina'],
    ];

    if (isset($aliasModulo[$modulo])) {
        foreach ($aliasModulo[$modulo] as $fallbackMod) {
            if (isset($permisos[$fallbackMod][$accion]) && ($permisos[$fallbackMod][$accion] == 1 || $permisos[$fallbackMod][$accion] === true)) {
                return true;
            }
            if ($accion === 'ver' && isset($permisos[$fallbackMod]) && is_array($permisos[$fallbackMod])) {
                foreach ($permisos[$fallbackMod] as $val) {
                    if ($val == 1 || $val === true) {
                        return true;
                    }
                }
            }
        }
    }

    return false;
}

/**
 * Retorna la URL base del sitio de forma dinámica según el host actual.
 */
function obtenerBaseUrl(): string {
    $host = $_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? null;
    if ($host) {
        $protocolo = 'http';
        if ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || 
            (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')) {
            $protocolo = 'https';
        }
        $scriptPath = $_SERVER['SCRIPT_NAME'];
        $dir = dirname($scriptPath);
        $dir = str_replace('\\', '/', $dir);
        $dir = rtrim($dir, '/');
        return "{$protocolo}://{$host}{$dir}";
    }
    return $_ENV['APP_URL'] ?? 'http://localhost/Cycsa/publico';
}

/**
 * Registra una acción de auditoría en la tabla `bitacora`.
 *
 * Firma legacy intacta. El 5.º argumento opcional $ctx escribe las columnas
 * de la migración 027 cuando existen:
 * entidad_tipo, entidad_id, id_os, usuario_rol, datos|datos_json.
 * Sin $ctx el INSERT usa solo las columnas históricas.
 * usuario_rol sale de $ctx o, si falta, de $_SESSION['usuario_rol'].
 */
function registrarBitacora(string $modulo, string $accion, string $descripcion, ?int $id_referencia = null, ?array $ctx = null): bool {
    try {
        $db = \Cycsa\Nucleo\Conexion::obtenerInstancia();
        
        $id_usuario = $_SESSION['usuario_id'] ?? null;
        $usuario_nombre = $_SESSION['usuario_nombre'] ?? 'Sistema / Cliente';
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

        $usarCtx = is_array($ctx) && bitacoraColumnasEntidadDisponibles($db);
        if (!$usarCtx) {
            $sql = "INSERT INTO bitacora (id_usuario, usuario_nombre, modulo, accion, descripcion, id_referencia, ip) 
                    VALUES (:id_usuario, :usuario_nombre, :modulo, :accion, :descripcion, :id_referencia, :ip)";
            $stmt = $db->prepare($sql);
            return $stmt->execute([
                'id_usuario' => $id_usuario,
                'usuario_nombre' => $usuario_nombre,
                'modulo' => $modulo,
                'accion' => $accion,
                'descripcion' => $descripcion,
                'id_referencia' => $id_referencia,
                'ip' => $ip
            ]);
        }

        $normalizado = bitacoraNormalizarContexto($ctx);
        $sql = "INSERT INTO bitacora (
                    id_usuario, usuario_nombre, modulo, accion, descripcion, id_referencia, ip,
                    entidad_tipo, entidad_id, id_os, usuario_rol, datos_json
                ) VALUES (
                    :id_usuario, :usuario_nombre, :modulo, :accion, :descripcion, :id_referencia, :ip,
                    :entidad_tipo, :entidad_id, :id_os, :usuario_rol, :datos_json
                )";
        $stmt = $db->prepare($sql);
        return $stmt->execute([
            'id_usuario' => $id_usuario,
            'usuario_nombre' => $usuario_nombre,
            'modulo' => $modulo,
            'accion' => $accion,
            'descripcion' => $descripcion,
            'id_referencia' => $id_referencia,
            'ip' => $ip,
            'entidad_tipo' => $normalizado['entidad_tipo'],
            'entidad_id' => $normalizado['entidad_id'],
            'id_os' => $normalizado['id_os'],
            'usuario_rol' => $normalizado['usuario_rol'],
            'datos_json' => $normalizado['datos_json'],
        ]);
    } catch (\Exception $e) {
        error_log("Error en bitácora: " . $e->getMessage());
        return false;
    }
}

/**
 * Atajo de auditoría ligada a una Orden de Servicio.
 * $extra: entidad_tipo (default os), entidad_id (default id de la O/S),
 * id_referencia (default id de la O/S), usuario_rol, datos.
 */
function registrarEventoOS(string $modulo, string $accion, string $descripcion, int $idOS, array $extra = []): bool {
    $idReferencia = array_key_exists('id_referencia', $extra)
        ? $extra['id_referencia']
        : ($idOS > 0 ? $idOS : null);
    if ($idReferencia !== null) {
        $idReferencia = (int)$idReferencia;
        if ($idReferencia <= 0) {
            $idReferencia = null;
        }
    }

    $ctx = [
        'entidad_tipo' => $extra['entidad_tipo'] ?? 'os',
        'entidad_id' => array_key_exists('entidad_id', $extra) ? $extra['entidad_id'] : ($idOS > 0 ? $idOS : null),
        'id_os' => $idOS > 0 ? $idOS : null,
    ];
    if (array_key_exists('usuario_rol', $extra)) {
        $ctx['usuario_rol'] = $extra['usuario_rol'];
    }
    if (array_key_exists('datos', $extra)) {
        $ctx['datos'] = $extra['datos'];
    }

    return registrarBitacora($modulo, $accion, $descripcion, $idReferencia, $ctx);
}

/**
 * true cuando la migración 027 ya agregó las cinco columnas de entidad.
 * Un resultado negativo no se cachea: la migración puede correr en el mismo proceso.
 */
function bitacoraColumnasEntidadDisponibles(?\PDO $db = null): bool {
    static $disponible = false;
    if ($disponible) {
        return true;
    }
    try {
        $db = $db ?: \Cycsa\Nucleo\Conexion::obtenerInstancia();
        $stmt = $db->query(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'bitacora'
               AND COLUMN_NAME IN ('entidad_tipo','entidad_id','id_os','usuario_rol','datos_json')"
        );
        $disponible = ((int)$stmt->fetchColumn()) >= 5;
    } catch (\Throwable $e) {
        $disponible = false;
    }
    return $disponible;
}

/**
 * Acciones cuyo id_referencia NO es el id de la O/S.
 * El legado solo se une a la línea de tiempo cuando el id sí es la orden.
 */
function bitacoraAccionesReferenciaNoOS(): array {
    return [
        'guardar_matriz',
        'subir_logo_acreditacion',
        'eliminar_logo_acreditacion',
        'enviar_matriz_cliente',
        'congelar_plantillas',
        'cambio_plantilla',
        'modificar_plan_rotura',
        'generar_informe_parcial',
        'revision_informe',
        'generar_informe_consolidado',
        'invalidar_informe_consolidado',
        'reemitir_informe',
        'reidentificar_muestra',
    ];
}

/**
 * @param array<string, mixed> $ctx
 * @return array{entidad_tipo:?string,entidad_id:?int,id_os:?int,usuario_rol:?string,datos_json:?string}
 */
function bitacoraNormalizarContexto(array $ctx): array {
    $tipo = isset($ctx['entidad_tipo']) ? trim((string)$ctx['entidad_tipo']) : '';
    $tipo = $tipo === '' ? null : mb_substr($tipo, 0, 40);

    $entidadId = bitacoraEnteroPositivo($ctx['entidad_id'] ?? null);
    $idOs = bitacoraEnteroPositivo($ctx['id_os'] ?? null);

    $rol = $ctx['usuario_rol'] ?? null;
    if ($rol === null || $rol === '') {
        $rol = $_SESSION['usuario_rol'] ?? null;
    }
    if ($rol === null || $rol === '') {
        $rol = null;
    } else {
        $rol = mb_substr((string)$rol, 0, 50);
    }

    $datos = $ctx['datos'] ?? ($ctx['datos_json'] ?? null);
    $datosJson = null;
    if (is_array($datos)) {
        $encoded = json_encode($datos, JSON_UNESCAPED_UNICODE);
        $datosJson = $encoded === false ? null : $encoded;
    } elseif (is_string($datos) && $datos !== '') {
        $datosJson = $datos;
    }

    return [
        'entidad_tipo' => $tipo,
        'entidad_id' => $entidadId,
        'id_os' => $idOs,
        'usuario_rol' => $rol,
        'datos_json' => $datosJson,
    ];
}

/**
 * @param mixed $valor
 */
function bitacoraEnteroPositivo($valor): ?int {
    if ($valor === null || $valor === '') {
        return null;
    }
    $numero = (int)$valor;
    return $numero > 0 ? $numero : null;
}

/**
 * Lectura de la bitácora de una O/S.
 * Roles 1 (administración), 2 (administración operativa) y 3 (supervisor),
 * o cualquier rol con tienePermiso('bitacora','ver').
 * El panel global /panel/bitacora sigue limitado al rol 1.
 */
function puedeVerBitacoraOS(): bool {
    $rol = (int)($_SESSION['usuario_rol'] ?? 0);
    if (in_array($rol, [1, 2, 3], true)) {
        return true;
    }
    return function_exists('tienePermiso') && tienePermiso('bitacora', 'ver');
}

/**
 * Línea de tiempo cronológica (más antiguo primero) de una Orden de Servicio.
 * 1) Filas con id_os.
 * 2) Legado mapeable: id_referencia = O/S en módulos de orden/operación/hoja/lab,
 *    excluyendo acciones cuyo id no es la O/S.
 * 3) Historial JSON de revisión de matrices (fuente=json). No sustituye resultados_json.
 *
 * Filtros opcionales: usuario, accion, entidad_tipo, entidad_id, desde, hasta (Y-m-d).
 *
 * @param array<string, mixed> $filtros
 */
function obtenerBitacoraOS(int $idOS, int $limite = 200, array $filtros = []): array {
    if ($idOS <= 0) {
        return [];
    }
    $limite = $limite > 0 ? $limite : 200;

    try {
        $db = \Cycsa\Nucleo\Conexion::obtenerInstancia();
        $filas = bitacoraConsultarFilasOS($db, $idOS);
        foreach (bitacoraHistorialJsonDeOS($db, $idOS) as $extra) {
            $filas[] = $extra;
        }
    } catch (\Throwable $e) {
        error_log('Error al obtener bitácora de O/S: ' . $e->getMessage());
        return [];
    }

    $filas = bitacoraAplicarFiltros($filas, $filtros);
    usort($filas, static function (array $a, array $b): int {
        $fa = (string)($a['fecha_creacion'] ?? '');
        $fb = (string)($b['fecha_creacion'] ?? '');
        if ($fa === $fb) {
            return ((int)($a['id'] ?? 0)) <=> ((int)($b['id'] ?? 0));
        }
        return $fa <=> $fb;
    });

    if (count($filas) > $limite) {
        $filas = array_slice($filas, -$limite);
    }
    return array_values($filas);
}

/**
 * @return array<int, array<string, mixed>>
 */
function bitacoraConsultarFilasOS(\PDO $db, int $idOS): array {
    $exclusiones = bitacoraAccionesReferenciaNoOS();
    $params = [];
    $marcas = [];
    foreach ($exclusiones as $i => $accion) {
        $clave = 'ex' . $i;
        $marcas[] = ':' . $clave;
        $params[$clave] = $accion;
    }
    $lista = implode(', ', $marcas);
    $modulos = "'ordenes_servicio','operaciones','hojas_servicio','laboratorio'";

    if (bitacoraColumnasEntidadDisponibles($db)) {
        $sql = "SELECT * FROM bitacora WHERE id_os = :id_os_directo
                UNION ALL
                SELECT * FROM bitacora
                WHERE id_os IS NULL
                  AND modulo IN ({$modulos})
                  AND id_referencia = :id_ref_legado
                  AND accion NOT IN ({$lista})";
        $params['id_os_directo'] = $idOS;
        $params['id_ref_legado'] = $idOS;
    } else {
        $sql = "SELECT * FROM bitacora
                WHERE modulo IN ({$modulos})
                  AND id_referencia = :id_ref_legado
                  AND accion NOT IN ({$lista})";
        $params['id_ref_legado'] = $idOS;
    }

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $filas = $stmt->fetchAll(\PDO::FETCH_ASSOC);
    return is_array($filas) ? $filas : [];
}

/**
 * @return array<int, array<string, mixed>>
 */
function bitacoraHistorialJsonDeOS(\PDO $db, int $idOS): array {
    try {
        $tieneDetalles = $db->query("SHOW TABLES LIKE 'cotizacion_detalles'")->fetch(PDO::FETCH_NUM);
        $tieneOrdenes = $db->query("SHOW TABLES LIKE 'ordenes_servicio'")->fetch(PDO::FETCH_NUM);
        if (!$tieneDetalles || !$tieneOrdenes) {
            return [];
        }
        $stmt = $db->prepare(
            "SELECT cd.id, cd.descripcion_ensayo, cd.resultados_json
             FROM cotizacion_detalles cd
             INNER JOIN ordenes_servicio os ON os.id_cotizacion = cd.id_cotizacion
             WHERE os.id = :id"
        );
        $stmt->execute(['id' => $idOS]);
        $salida = [];
        while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
            $salida = array_merge($salida, bitacoraFilasDesdeHistorialMatriz(
                $idOS,
                (int)$row['id'],
                (string)($row['descripcion_ensayo'] ?? 'ensayo'),
                isset($row['resultados_json']) ? (string)$row['resultados_json'] : null
            ));
        }
        return $salida;
    } catch (\Throwable $e) {
        error_log('Bitácora O/S: historial JSON de matriz no disponible: ' . $e->getMessage());
        return [];
    }
}

/**
 * Convierte revision.historial de resultados_json en filas de línea de tiempo.
 * fuente=json. No escribe ni reemplaza el JSON de la matriz.
 *
 * @return array<int, array<string, mixed>>
 */
function bitacoraFilasDesdeHistorialMatriz(int $idOS, int $idDetalle, string $descripcionEnsayo, ?string $resultadosJson): array {
    if ($resultadosJson === null || $resultadosJson === '') {
        return [];
    }
    $dec = json_decode($resultadosJson, true);
    if (!is_array($dec)) {
        return [];
    }
    $historial = $dec['revision']['historial'] ?? null;
    if (!is_array($historial)) {
        return [];
    }

    $filas = [];
    foreach ($historial as $item) {
        if (!is_array($item)) {
            continue;
        }
        $accionJson = trim((string)($item['accion'] ?? 'evento_matriz'));
        if ($accionJson === '') {
            $accionJson = 'evento_matriz';
        }
        $nota = trim((string)($item['nota'] ?? ($item['motivo'] ?? '')));
        $filas[] = [
            'id' => null,
            'id_usuario' => $item['usuario_id'] ?? null,
            'usuario_nombre' => (string)($item['usuario'] ?? 'Sistema / Cliente'),
            'usuario_rol' => null,
            'modulo' => 'operaciones',
            'accion' => $accionJson,
            'descripcion' => 'Historial de matriz (' . $descripcionEnsayo . '): ' . $accionJson . ($nota !== '' ? ' — ' . $nota : ''),
            'id_referencia' => $idDetalle,
            'ip' => null,
            'fecha_creacion' => (string)($item['fecha'] ?? ''),
            'entidad_tipo' => 'matriz',
            'entidad_id' => $idDetalle,
            'id_os' => $idOS,
            'datos_json' => null,
            'fuente' => 'json',
        ];
    }
    return $filas;
}

/**
 * @param array<int, array<string, mixed>> $filas
 * @param array<string, mixed> $filtros
 * @return array<int, array<string, mixed>>
 */
function bitacoraAplicarFiltros(array $filas, array $filtros): array {
    $usuario = trim((string)($filtros['usuario'] ?? ''));
    $accion = trim((string)($filtros['accion'] ?? ''));
    $entidad = trim((string)($filtros['entidad_tipo'] ?? ''));
    $entidadId = bitacoraEnteroPositivo($filtros['entidad_id'] ?? null) ?? 0;
    $desde = bitacoraFechaFiltro($filtros['desde'] ?? '');
    $hasta = bitacoraFechaFiltro($filtros['hasta'] ?? '');

    if ($usuario === '' && $accion === '' && $entidad === '' && $entidadId === 0 && $desde === '' && $hasta === '') {
        return $filas;
    }

    $salida = [];
    foreach ($filas as $fila) {
        if ($usuario !== '') {
            $nombre = (string)($fila['usuario_nombre'] ?? '');
            $idUsuario = (string)($fila['id_usuario'] ?? '');
            if (mb_stripos($nombre, $usuario) === false && $idUsuario !== $usuario) {
                continue;
            }
        }
        if ($accion !== '' && (string)($fila['accion'] ?? '') !== $accion) {
            continue;
        }
        if ($entidad !== '' && (string)($fila['entidad_tipo'] ?? '') !== $entidad) {
            continue;
        }
        if ($entidadId > 0 && (int)($fila['entidad_id'] ?? 0) !== $entidadId) {
            continue;
        }
        $fecha = substr((string)($fila['fecha_creacion'] ?? ''), 0, 10);
        if ($desde !== '' && ($fecha === '' || $fecha < $desde)) {
            continue;
        }
        if ($hasta !== '' && ($fecha === '' || $fecha > $hasta)) {
            continue;
        }
        $salida[] = $fila;
    }
    return $salida;
}

/**
 * @param mixed $valor
 */
function bitacoraFechaFiltro($valor): string {
    $texto = trim((string)$valor);
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $texto) ? $texto : '';
}

function bitacoraIdOsPorDetalleEnsayo(int $idDetalle): int {
    if ($idDetalle <= 0) {
        return 0;
    }
    try {
        $db = \Cycsa\Nucleo\Conexion::obtenerInstancia();
        $stmt = $db->prepare(
            "SELECT os.id
             FROM cotizacion_detalles cd
             INNER JOIN ordenes_servicio os ON os.id_cotizacion = cd.id_cotizacion
             WHERE cd.id = :id
             ORDER BY os.id DESC
             LIMIT 1"
        );
        $stmt->execute(['id' => $idDetalle]);
        return (int)$stmt->fetchColumn();
    } catch (\Throwable $e) {
        return 0;
    }
}

/**
 * Obtiene los registros de bitácora filtrados por módulo.
 */
function obtenerBitacoraModulo(string $modulo, int $limite = 50): array {
    try {
        $db = \Cycsa\Nucleo\Conexion::obtenerInstancia();
        $sql = "SELECT * FROM bitacora WHERE modulo = :modulo ORDER BY id DESC LIMIT :limite";
        $stmt = $db->prepare($sql);
        $stmt->bindValue(':modulo', $modulo, \PDO::PARAM_STR);
        $stmt->bindValue(':limite', $limite, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    } catch (\Exception $e) {
        error_log('Error al obtener bitácora del módulo: ' . $e->getMessage());
        return [];
    }
}

/**
 * Genera un gráfico de curva granulométrica en formato SVG vectorial nativo (escala semilogarítmica).
 */
function generarGraficoGranulometriaSVG(array $filas): string {
    $aperturas = [
        "2\"" => 50.0, "1 1/2\"" => 37.5, "1\"" => 25.0, "3/4\"" => 19.0, "1/2\"" => 12.5, "3/8\"" => 9.5,
        "No. 4" => 4.75, "No. 8" => 2.36, "No. 10" => 2.0, "No. 16" => 1.18, "No. 20" => 0.85, "No. 30" => 0.60,
        "No. 40" => 0.42, "No. 50" => 0.30, "No. 60" => 0.25, "No. 80" => 0.18, "No. 100" => 0.15, "No. 140" => 0.11,
        "No. 200" => 0.075
    ];

    $width = 540;
    $height = 260;
    $marginLeft = 50;
    $marginRight = 20;
    $marginTop = 20;
    $marginBottom = 40;

    $plotWidth = $width - $marginLeft - $marginRight;
    $plotHeight = $height - $marginTop - $marginBottom;

    $logMin = -2; // 0.01 mm
    $logMax = 2;  // 100 mm
    $logRange = $logMax - $logMin;

    // Grid lines for Y-axis (Porcentaje que pasa, 0% to 100%, every 10%)
    $svgGridY = '';
    for ($i = 0; $i <= 100; $i += 10) {
        $y = $marginTop + (1 - $i / 100) * $plotHeight;
        $svgGridY .= "<line x1=\"$marginLeft\" y1=\"$y\" x2=\"" . ($width - $marginRight) . "\" y2=\"$y\" stroke=\"#e2e8f0\" stroke-width=\"1\" />";
        $svgGridY .= "<text x=\"" . ($marginLeft - 8) . "\" y=\"" . ($y + 3) . "\" font-size=\"8\" text-anchor=\"end\" fill=\"#64748b\">$i%</text>";
    }

    // Grid lines for X-axis (Logarithmic, 0.01 to 100)
    $svgGridX = '';
    $labels = [0.01 => '0.01', 0.1 => '0.1', 1 => '1', 10 => '10', 100 => '100'];
    
    // Major cycles
    for ($c = $logMin; $c <= $logMax; $c++) {
        $val = pow(10, $c);
        $xPercent = ($c - $logMin) / $logRange;
        $x = $marginLeft + $xPercent * $plotWidth;
        
        $svgGridX .= "<line x1=\"$x\" y1=\"$marginTop\" x2=\"$x\" y2=\"" . ($height - $marginBottom) . "\" stroke=\"#cbd5e1\" stroke-width=\"1.5\" />";
        
        if (isset($labels[$val])) {
            $svgGridX .= "<text x=\"$x\" y=\"" . ($height - $marginBottom + 12) . "\" font-size=\"8\" text-anchor=\"middle\" fill=\"#64748b\">" . $labels[$val] . " mm</text>";
        }
        
        // Sub-grid lines (2 to 9)
        if ($c < $logMax) {
            for ($s = 2; $s <= 9; $s++) {
                $subVal = $s * $val;
                $logSub = log10($subVal);
                $subXPercent = ($logSub - $logMin) / $logRange;
                $subX = $marginLeft + $subXPercent * $plotWidth;
                $svgGridX .= "<line x1=\"$subX\" y1=\"$marginTop\" x2=\"$subX\" y2=\"" . ($height - $marginBottom) . "\" stroke=\"#f1f5f9\" stroke-width=\"0.8\" />";
            }
        }
    }

    // Parse data points
    $pointsSample = [];
    $pointsMin = [];
    $pointsMax = [];

    foreach ($filas as $fila) {
        // Find keys using case-insensitive lookup
        $mallaKey = '';
        foreach ($fila as $k => $v) {
            if (mb_strtolower(trim($k)) === 'malla') {
                $mallaKey = $k;
                break;
            }
        }
        if (empty($mallaKey)) continue;

        $mallaVal = trim($fila[$mallaKey]);
        if (isset($aperturas[$mallaVal])) {
            $apertureSize = $aperturas[$mallaVal];
            $logAperture = log10($apertureSize);
            $xPercent = ($logAperture - $logMin) / $logRange;
            $x = $marginLeft + $xPercent * $plotWidth;

            // Sample % que pasa
            $qpKey = '';
            foreach ($fila as $k => $v) {
                $kLower = mb_strtolower(trim($k));
                if (strpos($kLower, 'pasa') !== false || strpos($kLower, 'resultado') !== false) {
                    $qpKey = $k;
                    break;
                }
            }
            if ($qpKey && $fila[$qpKey] !== '' && $fila[$qpKey] !== null && $fila[$qpKey] !== '—') {
                $qpVal = floatval($fila[$qpKey]);
                $yPercent = $qpVal / 100;
                $y = $marginTop + (1 - $yPercent) * $plotHeight;
                $pointsSample[] = "$x,$y";
            }

            // Min limit
            $minKey = '';
            foreach ($fila as $k => $v) {
                $kLower = mb_strtolower(trim($k));
                if (strpos($kLower, 'mín') !== false || strpos($kLower, 'min') !== false) {
                    $minKey = $k;
                    break;
                }
            }
            if ($minKey && $fila[$minKey] !== '' && $fila[$minKey] !== null && $fila[$minKey] !== '—') {
                $minVal = floatval($fila[$minKey]);
                $yPercent = $minVal / 100;
                $y = $marginTop + (1 - $yPercent) * $plotHeight;
                $pointsMin[] = "$x,$y";
            }

            // Max limit
            $maxKey = '';
            foreach ($fila as $k => $v) {
                $kLower = mb_strtolower(trim($k));
                if (strpos($kLower, 'máx') !== false || strpos($kLower, 'max') !== false) {
                    $maxKey = $k;
                    break;
                }
            }
            if ($maxKey && $fila[$maxKey] !== '' && $fila[$maxKey] !== null && $fila[$maxKey] !== '—') {
                $maxVal = floatval($fila[$maxKey]);
                $yPercent = $maxVal / 100;
                $y = $marginTop + (1 - $yPercent) * $plotHeight;
                $pointsMax[] = "$x,$y";
            }
        }
    }

    $pathsSvg = '';

    // Draw Min limit line (Red dashed)
    if (count($pointsMin) > 1) {
        $pathsSvg .= "<polyline points=\"" . implode(' ', $pointsMin) . "\" fill=\"none\" stroke=\"#ef4444\" stroke-width=\"1.5\" stroke-dasharray=\"3,3\" />";
    }
    // Draw Max limit line (Red dashed)
    if (count($pointsMax) > 1) {
        $pathsSvg .= "<polyline points=\"" . implode(' ', $pointsMax) . "\" fill=\"none\" stroke=\"#ef4444\" stroke-width=\"1.5\" stroke-dasharray=\"3,3\" />";
    }
    // Draw Sample line (Blue solid thicker)
    if (count($pointsSample) > 1) {
        $pathsSvg .= "<polyline points=\"" . implode(' ', $pointsSample) . "\" fill=\"none\" stroke=\"#1e40af\" stroke-width=\"2.5\" />";
        // Draw points markers
        foreach ($pointsSample as $pt) {
            list($px, $py) = explode(',', $pt);
            $pathsSvg .= "<circle cx=\"$px\" cy=\"$py\" r=\"3\" fill=\"#1e40af\" />";
        }
    }

    return "
    <svg width=\"$width\" height=\"$height\" viewBox=\"0 0 $width $height\" style=\"display: block; margin: 10px auto; background-color: #ffffff;\">
        <!-- Axes background -->
        <rect x=\"$marginLeft\" y=\"$marginTop\" width=\"$plotWidth\" height=\"$plotHeight\" fill=\"none\" stroke=\"#1e293b\" stroke-width=\"1.5\" />
        <!-- Grid lines -->
        $svgGridY
        $svgGridX
        <!-- Paths -->
        $pathsSvg
        <!-- Legend -->
        <g transform=\"translate(" . ($marginLeft + 10) . ", " . ($height - 15) . ")\">
            <line x1=\"0\" y1=\"5\" x2=\"15\" y2=\"5\" stroke=\"#1e40af\" stroke-width=\"2.5\" />
            <circle cx=\"7.5\" cy=\"5\" r=\"2.5\" fill=\"#1e40af\" />
            <text x=\"20\" y=\"8\" font-size=\"8\" fill=\"#1e293b\" font-weight=\"bold\">Muestra</text>
            
            <line x1=\"80\" y1=\"5\" x2=\"95\" y2=\"5\" stroke=\"#ef4444\" stroke-width=\"1.5\" stroke-dasharray=\"3,3\" />
            <text x=\"100\" y=\"8\" font-size=\"8\" fill=\"#ef4444\" font-weight=\"bold\">Límites especificados</text>
        </g>
    </svg>
    ";
}

/**
 * Genera el reporte de ensayo PDF para un producto/ensayo específico usando Dompdf.
 */
function generarReporteEnsayoPDF(array $cotizacion, array $detalle, array $columnas, array $filas, string $codigoReporte = '', $version = null, ?string $observacionesSupervisor = null, int $ocultarCumplimiento = 0): string {
    $options = new Options();
    $options->set('isHtml5ParserEnabled', true);
    $options->set('isRemoteEnabled', false);
    $options->set('tempDir', dirname(__DIR__, 2) . '/storage/cache');
    $options->set('fontCache', dirname(__DIR__, 2) . '/storage/cache');
    $dompdf = new Dompdf($options);

    $logoPath = dirname(__DIR__, 2) . '/publico/img/logo_cycsa.jpg';
    $logoBase64 = '';
    if (file_exists($logoPath)) {
        $logoBase64 = 'data:image/jpeg;base64,' . base64_encode(file_get_contents($logoPath));
    }

    $bgPath = dirname(__DIR__, 2) . '/publico/img/hoja_horizontal.jpg';
    $bgBase64 = '';
    if (file_exists($bgPath)) {
        $bgBase64 = 'data:image/jpeg;base64,' . base64_encode(file_get_contents($bgPath));
    }

    $logoHtml = '';
    if (!extension_loaded('gd') || empty($bgBase64)) {
        if (!empty($logoBase64)) {
            $logoHtml = '<img src="' . $logoBase64 . '" style="height: 38px; margin-bottom: 4px;"><br>';
        } else {
            $logoHtml = '<span style="font-size: 20px; font-weight: bold; color: #103487;">CYCSA</span><br>';
        }
        $logoHtml .= '
            <span style="font-size: 8px; color: #64748b; text-transform: uppercase; letter-spacing: 0.5px; font-weight: bold; display: block; margin-bottom: 2px;">Laboratorio de Ensayos y Control de Calidad</span>
            <span style="font-size: 7.5px; color: #64748b; line-height: 1.2;">
                Km 83.5 Carretera León-Managua, León, Nicaragua
            </span>';
    }

    $bodyStyle = "margin: 0; padding: 1.5cm;";
    $headerClass = '';
    $headerStyle = 'width: 100%; border-bottom: 2px solid #103487; padding-bottom: 8px; margin-bottom: 12px; border-collapse: collapse;';
    if (extension_loaded('gd') && !empty($bgBase64)) {
        $bodyStyle = "margin: 0; padding: 5.2cm 2.0cm 2.0cm 2.0cm; background-image: url('{$bgBase64}'); background-size: 100% 100%; background-repeat: no-repeat;";
        $headerClass = 'class="header-absolute"';
        $headerStyle = 'border-collapse: collapse; width: 45%;';
    }

    // Filtrar columna de validación ("Cumple / No Cumple / Estado") si el cliente lo solicita
    if ($ocultarCumplimiento == 1) {
        $colsFiltradas = [];
        foreach ($columnas as $c) {
            $cLow = mb_strtolower(trim($c));
            if (strpos($cLow, 'estado') !== false || strpos($cLow, 'cumple') !== false || strpos($cLow, 'alerta') !== false) {
                continue;
            }
            $colsFiltradas[] = $c;
        }
        $columnas = $colsFiltradas;
    }

    $graficoHtml = '';
    $archivoMarkdown = $detalle['archivo_markdown'] ?? '';
    $esGranulometriaReport = (strpos($archivoMarkdown, 'granulometria') !== false || strpos($archivoMarkdown, 'granulomnetria') !== false);
    if ($esGranulometriaReport) {
        $graficoHtml = "
        <div style=\"page-break-before: always; text-align: center; padding-top: 10px;\">
            <h4 style=\"margin-top: 0; color: #1e293b; font-size: 11px; text-transform: uppercase; letter-spacing: 0.5px; border-bottom: 2px solid #103487; padding-bottom: 4px; display: inline-block;\">Curva de Distribución Granulométrica</h4>
            <div style=\"margin: 15px auto;\">
                " . generarGraficoGranulometriaSVG($filas) . "
            </div>
        </div>";
    }

    $fechaMuestreo = $cotizacion['fecha_creacion'] ? date('d/m/Y', strtotime($cotizacion['fecha_creacion'])) : date('d/m/Y');
    $fechaIngreso = date('d/m/Y', strtotime($cotizacion['fecha_creacion']));
    $fechaEjecucion = $cotizacion['fecha_entrega'] ? date('d/m/Y', strtotime($cotizacion['fecha_entrega'])) : date('d/m/Y');
    $fechaEmision = date('d/m/Y');

    // Header table columns rendering
    $theadHtml = '';
    foreach ($columnas as $col) {
        $theadHtml .= "<th style=\"border: 1px solid #cbd5e1; padding: 4px 6px; text-align: left; font-size: 8.5px; color: #475569; text-transform: uppercase; font-weight: bold;\">" . htmlspecialchars($col, ENT_QUOTES, 'UTF-8') . "</th>";
    }

    // Body rows rendering
    $tbodyHtml = '';
    if (empty($filas)) {
        for ($i = 0; $i < 5; $i++) {
            $tbodyHtml .= "<tr>";
            foreach ($columnas as $col) {
                $tbodyHtml .= "<td style=\"border: 1px solid #cbd5e1; padding: 5px 6px; height: 14px;\">&nbsp;</td>";
            }
            $tbodyHtml .= "</tr>";
        }
    } else {
        foreach ($filas as $fila) {
            $tbodyHtml .= "<tr>";
            foreach ($columnas as $col) {
                $val = $fila[$col] ?? '';
                $tbodyHtml .= "<td style=\"border: 1px solid #cbd5e1; padding: 4px 6px; font-size: 8.5px;\">" . htmlspecialchars($val, ENT_QUOTES, 'UTF-8') . "</td>";
            }
            $tbodyHtml .= "</tr>";
        }
    }

    $clienteNombre = htmlspecialchars($cotizacion['cliente_nombre'] ?? '', ENT_QUOTES, 'UTF-8');
    $proyectoNombre = htmlspecialchars($cotizacion['nombre_proyecto'] ?? '', ENT_QUOTES, 'UTF-8');
    $direccionProyecto = htmlspecialchars($cotizacion['direccion_proyecto'] ?? 'N/A', ENT_QUOTES, 'UTF-8');
    $tipoMuestra = htmlspecialchars($detalle['tipo_muestra'] ?? 'Suelo', ENT_QUOTES, 'UTF-8');
    $procedimientoMuestreo = htmlspecialchars($detalle['procedimiento_muestreo'] ?? 'Aleatorio', ENT_QUOTES, 'UTF-8');
    $ensayoRealizado = htmlspecialchars($detalle['descripcion_ensayo'] ?? '', ENT_QUOTES, 'UTF-8');
    $codigoFormato = htmlspecialchars($detalle['codigo_formato'] ?? 'CYCSA-RT-FM-22', ENT_QUOTES, 'UTF-8');
    $normaAstm = htmlspecialchars($detalle['norma_astm'] ?? 'N/A', ENT_QUOTES, 'UTF-8');
    $nombreFormato = htmlspecialchars($detalle['formato_nombre'] ?? 'Informe de Ensayo', ENT_QUOTES, 'UTF-8');

    $observacionesSupervisorHtml = '';
    if (!empty($observacionesSupervisor)) {
        $observacionesSupervisorHtml = "
        <div style=\"margin-top: 15px; padding: 8px 12px; background-color: transparent; border: 1px solid #cbd5e1; border-radius: 4px; font-size: 8.5px;\">
            <strong style=\"color: #103487; text-transform: uppercase;\">Observaciones y Comentarios del Supervisor:</strong><br>
            <span style=\"color: #334155;\">" . nl2br(htmlspecialchars($observacionesSupervisor, ENT_QUOTES, 'UTF-8')) . "</span>
        </div>";
    }

    $html = "
    <!DOCTYPE html>
    <html lang=\"es\">
    <head>
        <meta charset=\"UTF-8\">
        <style>
            @page {
                size: A4 landscape;
                margin: 0;
            }
            body {
                font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
                color: #1e293b;
                line-height: 1.4;
                font-size: 9.5px;
                {$bodyStyle}
            }
            table, thead, tbody, tr, th, td {
                background: transparent !important;
                background-color: transparent !important;
            }
            .header-absolute {
                position: absolute;
                top: 1.2cm;
                right: 2.0cm;
                width: 45%;
                text-align: right;
            }
        </style>
    </head>
    <body>
        <!-- Header -->
        <table {$headerClass} style=\"{$headerStyle}\">
            <tr>
                <td style=\"width: 60%; vertical-align: top;\">
                    {$logoHtml}
                </td>
                <td style=\"text-align: right; vertical-align: top;\">
                    <span style=\"font-size: 12px; font-weight: bold; color: #103487;\">" . strtoupper($nombreFormato) . "</span><br>
                    <span style=\"font-size: 11px; font-weight: bold; color: #1e293b; margin: 2px 0; display: block;\">{$codigoFormato}</span>
                    " . (!empty($codigoReporte) ? "<span style=\"font-size: 10px; font-weight: bold; color: #ef4444; display: block; margin-top: 4px;\">Informe No: " . htmlspecialchars($codigoReporte, ENT_QUOTES, 'UTF-8') . "</span>" : "") . "
                </td>
            </tr>
        </table>

        <!-- Metadata Grid -->
        <table style=\"width: 100%; margin-bottom: 15px; border-collapse: collapse; font-size: 9px;\">
            <tr>
                <td style=\"width: 18%; padding: 3px 0; color: #64748b;\">Nombre del cliente:</td>
                <td style=\"width: 32%; padding: 3px 0; font-weight: bold;\">{$clienteNombre}</td>
                <td style=\"width: 18%; padding: 3px 0; color: #64748b;\">Proyecto:</td>
                <td style=\"width: 32%; padding: 3px 0; font-weight: bold;\">{$proyectoNombre}</td>
            </tr>
            <tr>
                <td style=\"padding: 3px 0; color: #64748b;\">Dirección:</td>
                <td style=\"padding: 3px 0;\">{$direccionProyecto}</td>
                <td style=\"padding: 3px 0; color: #64748b;\">Fecha muestreo:</td>
                <td style=\"padding: 3px 0;\">{$fechaMuestreo}</td>
            </tr>
            <tr>
                <td style=\"padding: 3px 0; color: #64748b;\">Fecha de ingreso:</td>
                <td style=\"padding: 3px 0;\">{$fechaIngreso}</td>
                <td style=\"padding: 3px 0; color: #64748b;\">Fecha de ejecución:</td>
                <td style=\"padding: 3px 0;\">{$fechaEjecucion}</td>
            </tr>
            <tr>
                <td style=\"padding: 3px 0; color: #64748b;\">Tipo de muestra:</td>
                <td style=\"padding: 3px 0;\">{$tipoMuestra}</td>
                <td style=\"padding: 3px 0; color: #64748b;\">Fecha de emisión:</td>
                <td style=\"padding: 3px 0;\">{$fechaEmision}</td>
            </tr>
            <tr>
                <td style=\"padding: 3px 0; color: #64748b;\">Procedimiento muestreo:</td>
                <td style=\"padding: 3px 0;\">{$procedimientoMuestreo}</td>
                <td style=\"padding: 3px 0; color: #64748b;\">Muestra tomada por:</td>
                <td style=\"padding: 3px 0;\">Laboratorio - Consultoría y Construcción S.A. CYCSA</td>
            </tr>
            <tr>
                <td style=\"padding: 3px 0; color: #64748b;\">Ensayo realizado:</td>
                <td style=\"padding: 3px 0; font-weight: bold;\" colspan=\"3\">{$ensayoRealizado} (Norma: {$normaAstm})</td>
            </tr>
        </table>

        <!-- Main Results Table -->
        <table style=\"width: 100%; border-collapse: collapse; margin-bottom: 15px;\">
            <thead>
                <tr style=\"background-color: #f1f5f9;\">
                    {$theadHtml}
                </tr>
            </thead>
            <tbody>
                {$tbodyHtml}
            </tbody>
        </table>

        {$observacionesSupervisorHtml}

        {$graficoHtml}

        <!-- Footer terms -->
        <div style=\"font-size: 8px; color: #64748b; line-height: 1.3; margin-top: 15px; border-top: 1px solid #cbd5e1; padding-top: 6px;\">
            Consultoría y Construcción SA. CYCSA es responsable únicamente de la exactitud de los resultados realizados en las muestras recibidas y tomadas en campo. No se debe de reproducir este informe de ensayo sin la aprobación formal de Consultoría y Construcción SA. CYCSA.
        </div>

        <!-- Signatures -->
        <table style=\"width: 100%; margin-top: 22px; margin-bottom: 12mm; border-collapse: collapse; background: transparent;\">
            <tr>
                <td style=\"width: 50%; text-align: center; vertical-align: bottom;\">
                    <div style=\"height: 28px;\"></div>
                    <div style=\"border-top: 1px solid #334155; width: 65%; margin: 0 auto; padding-top: 4px; font-size: 9px;\">
                        <strong>" . htmlspecialchars((string)(resolverFirmantesInforme($detalle)['revisado_nombre']), ENT_QUOTES, 'UTF-8') . "</strong><br>
                        " . htmlspecialchars((string)(resolverFirmantesInforme($detalle)['revisado_cargo']), ENT_QUOTES, 'UTF-8') . "
                    </div>
                </td>
                <td style=\"width: 50%; text-align: center; vertical-align: bottom;\">
                    <div style=\"height: 28px;\"></div>
                    <div style=\"border-top: 1px solid #334155; width: 65%; margin: 0 auto; padding-top: 4px; font-size: 9px;\">
                        <strong>" . htmlspecialchars((string)(resolverFirmantesInforme($detalle)['aprobado_nombre']), ENT_QUOTES, 'UTF-8') . "</strong><br>
                        " . htmlspecialchars((string)(resolverFirmantesInforme($detalle)['aprobado_cargo']), ENT_QUOTES, 'UTF-8') . "
                    </div>
                </td>
            </tr>
        </table>
    </body>
    </html>";

    $dompdf->loadHtml($html);
    $dompdf->setPaper('A4', 'landscape');
    $dompdf->render();

    $bottomMargin = !empty($bgBase64) ? 52 : 24;
    $rightMargin = !empty($bgBase64) ? 60 : 40;
    agregarNumeracionPaginasDompdf($dompdf, 'Página {PAGE_NUM} de {PAGE_COUNT}', $bottomMargin, $rightMargin, 9.0, [0.06, 0.20, 0.53], true);

    return $dompdf->output();
}

/**
 * Genera el contenido binario de la Matriz Técnica Oficial de Resultados en formato PDF (Letter Landscape) usando Dompdf,
 * incorporando el membrete oficial horizontal CYCSA, tabla de metadatos, banner de procedimiento y norma ASTM,
 * tabla de resultados técnicos calculados, notas de acreditación ISO/IEC 17025, firmas de responsabilidad técnica
 * y numeración protegida oficial.
 *
/**
 * Resuelve y unifica los metadatos oficiales del informe de ensayo (ISO/IEC 17025)
 * capturando datos dinámicos de los procesos anteriores (Cotización, OS, Muestreo, Recepción, Hoja de Campo)
 * o de los valores previamente guardados.
 */
function obtenerEsquemaPlantillaEnsayo(?string $archivoMd, ?int $formatoId = null): array {
    $ruta = dirname(__DIR__, 2) . '/database/ensayos/formatos_schema.json';
    $base = is_file($ruta) ? (json_decode(file_get_contents($ruta), true) ?: []) : [];
    $archivo = basename($archivoMd ?? '');
    $esquemaBase = $base[$archivo] ?? [];
    if (!$esquemaBase && $archivo !== '') {
        $normalizar = static fn(string $texto): string => strtolower(strtr($texto, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n'
        ]));
        foreach ($base as $nombre => $esquema) {
            if ($normalizar($nombre) === $normalizar($archivo)) {
                $esquemaBase = $esquema;
                break;
            }
        }
    }
    if ($formatoId === null && $archivo === '') return $esquemaBase;
    try {
        $db = \Cycsa\Nucleo\Conexion::obtenerInstancia();
        if ($formatoId !== null && $formatoId > 0) {
            $stmt = $db->prepare('SELECT configuracion_json FROM formatos_ensayos WHERE id = :id LIMIT 1');
            $stmt->execute(['id' => $formatoId]);
        } else {
            $stmt = $db->prepare('SELECT configuracion_json FROM formatos_ensayos WHERE archivo_markdown = :archivo LIMIT 1');
            $stmt->execute(['archivo' => $archivo]);
        }
        $json = $stmt->fetchColumn();
        $config = is_string($json) ? json_decode($json, true) : null;
        if (is_array($config) && $config) return array_replace($esquemaBase, $config);
    } catch (\Throwable $e) {
        // Instalaciones aún sin migrar siguen utilizando el esquema de fábrica.
    }
    return $esquemaBase;
}

function normalizarTextoClavePHP(string $txt): string {
    if (empty($txt)) return '';
    $txt = str_replace(['²', '³'], ['2', '3'], $txt);
    $txt = mb_strtolower($txt, 'UTF-8');
    $txt = str_replace(
        ['á', 'é', 'í', 'ó', 'ú', 'ñ'],
        ['a', 'e', 'i', 'o', 'u', 'n'],
        $txt
    );
    return preg_replace('/[^a-z0-9]/', '', $txt);
}

function extraerUnidadDeNombreColumnaPHP(string $nombreCol): string {
    if (preg_match('/\(([^)]+)\)/', $nombreCol, $m)) {
        $u = trim(mb_strtolower($m[1], 'UTF-8'));
        return str_replace(['²', '³'], ['2', '3'], $u);
    }
    return '';
}

function convertirUnidadMedicionPHP(float $val, string $uOri, string $uDes): float {
    $uOri = strtolower($uOri);
    $uDes = strtolower($uDes);
    if ($uOri === $uDes || empty($uOri) || empty($uDes)) return $val;

    // Carga / Masa: kg <-> lb
    if ($uOri === 'kg' && $uDes === 'lb') return round($val * 2.20462262, 1);
    if ($uOri === 'lb' && $uDes === 'kg') return round($val * 0.45359237, 1);

    // Área: cm² <-> in²
    if ($uOri === 'cm2' && $uDes === 'in2') return round($val / 6.4516, 2);
    if ($uOri === 'in2' && $uDes === 'cm2') return round($val * 6.4516, 2);

    // Resistencia / Presión: kg/cm² <-> lb/in² (psi)
    if (($uOri === 'kg/cm2' || $uOri === 'kgcm2') && ($uDes === 'lb/in2' || $uDes === 'lbin2' || $uDes === 'psi')) {
        return round($val * 14.223343, 1);
    }
    if (($uOri === 'lb/in2' || $uOri === 'lbin2' || $uOri === 'psi') && ($uDes === 'kg/cm2' || $uDes === 'kgcm2')) {
        return round($val * 0.070307, 1);
    }

    // Longitud: in <-> cm (Revenimiento oficial ASTM C143 / RT-FM-61 redondeado a 0.5 cm)
    if ($uOri === 'in' && $uDes === 'cm') {
        return class_exists(\Cycsa\Modulos\Operaciones\Servicios\ConfigCalculoLabServicio::class)
            ? \Cycsa\Modulos\Operaciones\Servicios\ConfigCalculoLabServicio::calcularRevenimientoCm($val)
            : (round($val * 2.54 * 2.0) / 2.0);
    }
    if ($uOri === 'cm' && $uDes === 'in') return round($val / 2.54, 2);

    return $val;
}

function buscarValorEnFilaPHP(array $fila, string $col, ?string $calcCol = null): string {
    if (isset($fila[$col]) && $fila[$col] !== null && trim((string)$fila[$col]) !== '') {
        return (string)$fila[$col];
    }
    if (!empty($calcCol) && isset($fila[$calcCol]) && $fila[$calcCol] !== null && trim((string)$fila[$calcCol]) !== '') {
        return (string)$fila[$calcCol];
    }

    $colNorm = normalizarTextoClavePHP($col);
    $calcNorm = !empty($calcCol) ? normalizarTextoClavePHP($calcCol) : '';
    $uDes = extraerUnidadDeNombreColumnaPHP($col) ?: (!empty($calcCol) ? extraerUnidadDeNombreColumnaPHP($calcCol) : '');

    // 1. Coincidencia normalizada directa
    foreach ($fila as $k => $v) {
        if (str_starts_with((string)$k, '_')) continue;
        $kNorm = normalizarTextoClavePHP((string)$k);
        if ($kNorm === $colNorm || (!empty($calcNorm) && $kNorm === $calcNorm)) {
            if ($v !== null && trim((string)$v) !== '') {
                $uOri = extraerUnidadDeNombreColumnaPHP((string)$k);
                if (!empty($uOri) && !empty($uDes) && $uOri !== $uDes && is_numeric(str_replace(['%', ' '], '', (string)$v))) {
                    return (string)convertirUnidadMedicionPHP((float)$v, $uOri, $uDes);
                }
                return (string)$v;
            }
        }
    }

    // 2. Coincidencia por grupos de sinónimos técnicos
    $gruposSinonimos = [
        ['carga', 'cargalb', 'cargakg', 'cargamaxima', 'cargamaximalb', 'cargamaximakg'],
        ['rcompresionkgcm2', 'resistenciakgcm2', 'rcompresionlbin2', 'rcompresionlbpin2', 'resistencialbin2', 'resistencialbpin2', 'rcompresionpsi', 'resistenciapsi', 'resistencia', 'rcompresion', 'resistenciaalacompresion'],
        ['fechadefabricacion', 'fechademoldeo', 'fechamoldeo', 'fechafabricacion', 'fechadecolado', 'fechacolado'],
        ['fechadeensayo', 'fechaensayo', 'fechaderuptura', 'fecharuptura'],
        ['edaddias', 'edad'],
        ['disenodeconcretolbin2', 'disenodeconcretokgcm2', 'fcespecificado', 'fckgcm2', 'fc', 'disenokgcm2', 'diseno'],
        ['areain2', 'areacm2', 'areain', 'areacm', 'area'],
        ['nombremuestra', 'nombredelamuestra', 'identificacion', 'muestra', 'codigodecampo', 'codigocampo'],
        ['revenin', 'revenimientoin', 'revenimiento'],
        ['revencm', 'revenimientocm'],
        ['tempc', 'temperaturac', 'temperatura', 'temp'],
        ['pesovolumetricokgm3', 'pesovolumetrico', 'pvsmaxkgm3', 'pvssitiokgm3', 'pvs'],
        ['pvsmaxkgm3', 'pvsmax'],
        ['pvssitiokgm3', 'pvssitiokgcm2', 'pvssitio'],
        ['humedaddepct', 'humedaddecampopct', 'humedadsitiopct', 'humedadcampo'],
        ['compactacionpp', 'compactacionpct', 'porcentajecompactacion'],
        ['diametrocm', 'diametroin', 'diametro'],
        ['porcentajeresistencia', 'porcentajecumplimiento'],
        ['tipodefractura', 'fractura']
    ];

    foreach ($gruposSinonimos as $grupo) {
        if (in_array($colNorm, $grupo, true) || (!empty($calcNorm) && in_array($calcNorm, $grupo, true))) {
            foreach ($fila as $k => $v) {
                if (str_starts_with((string)$k, '_')) continue;
                $kNorm = normalizarTextoClavePHP((string)$k);
                if (in_array($kNorm, $grupo, true)) {
                    if ($v !== null && trim((string)$v) !== '') {
                        $uOri = extraerUnidadDeNombreColumnaPHP((string)$k);
                        if (!empty($uOri) && !empty($uDes) && $uOri !== $uDes && is_numeric(str_replace(['%', ' '], '', (string)$v))) {
                            return (string)convertirUnidadMedicionPHP((float)$v, $uOri, $uDes);
                        }
                        return (string)$v;
                    }
                }
            }
        }
    }

    // 3. Fallback para Nombre muestra
    if ($colNorm === 'nombremuestra' || $calcNorm === 'nombremuestra') {
        if (!empty($fila['_muestra_origen'])) return $fila['_muestra_origen'] . ' (Réplica CR)';
        if (!empty($fila['Código laboratorio'])) return (string)$fila['Código laboratorio'];
    }

    return '';
}

/**
 * Devuelve la URL pública del logotipo oficial precargado de acreditación (PJLA Testing Accreditation # 134013).
 */
function obtenerLogoAcreditacionOficialUrl(): string {
    $rutaPjla = dirname(__DIR__, 2) . '/publico/img/sello_acreditacion_pjla_134013.png';
    if (is_file($rutaPjla)) {
        return '/Cycsa/publico/img/sello_acreditacion_pjla_134013.png';
    }
    return '/Cycsa/publico/img/sello_acreditacion_default.jpeg';
}

/**
 * Listado oficial de los 11 archivos de formatos de ensayo acreditados ante PJLA (# 134013) en CYCSA
 * (sincronizado 1:1 con los 11 PDFs oficiales acreditados CYCSA-PE-02/06/07/09/16/18/25/30/32).
 *
 * @return string[]
 */
function obtenerArchivosFormatosAcreditadosOficiales(): array {
    return [
        'compactacion_densimetro_nuclear.md',
        'formato_de_granulometria_de_suelo.md',
        'formato_de_resistencia_de_a_la_flexion.md',
        'formato_de_reveniemiento_y_temperatura.md',
        'formato_ge_absorcion_agregado_fino.md',
        'formato_ge_absorcion_agregado_grueso.md',
        'granulomnetria_de_agregados.md',
        'proctor_estandar.md',
        'proctor_modificado.md',
        'resistencia_de_adoquines.md',
        'resistencia_de_concreto.md',
    ];
}

/**
 * Determina si un ensayo / formato es acreditado por defecto (PJLA # 134013).
 * Cuando el archivo de formato (.md) está identificado, prevalece estrictamente
 * el catálogo oficial de los 11 formatos acreditados (evitando mostrar el logo
 * PJLA en formatos no acreditados como Bloques, Mortero, Cono de Arena, etc.).
 */
function esEnsayoAcreditadoPorDefecto(array $detalle, array $schemaInfo = []): bool {
    if (array_key_exists('es_acreditado', $schemaInfo) && $schemaInfo['es_acreditado'] !== null && $schemaInfo['es_acreditado'] !== '') {
        $v = $schemaInfo['es_acreditado'];
        if (is_bool($v)) return $v;
        if (is_numeric($v)) return ((int)$v) === 1;
        $s = mb_strtolower(trim((string)$v), 'UTF-8');
        return in_array($s, ['1', 'true', 'si', 'sí', 'acreditado', 'yes'], true);
    }

    $archivoMd = basename(trim((string)($detalle['archivo_markdown'] ?? ($schemaInfo['archivo_markdown'] ?? ''))));
    if ($archivoMd !== '') {
        $norm = strtolower(strtr($archivoMd, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n']));
        return in_array($norm, obtenerArchivosFormatosAcreditadosOficiales(), true);
    }

    $estatusProd = mb_strtolower(trim((string)($detalle['producto_estatus'] ?? ($detalle['prod_estatus'] ?? ($detalle['estatus_producto'] ?? ($detalle['estatus'] ?? ''))))), 'UTF-8');
    return ($estatusProd === 'acreditado');
}

/**
 * Resuelve dinámicamente las dos firmas oficiales del informe de ensayo
 * (izquierda: Revisado por; derecha: Aprobado por) capturando directamente
 * los nombres de los usuarios reales que revisaron y aprobaron.
 *
 * @return array{revisado_nombre: string, revisado_cargo: string, aprobado_nombre: string, aprobado_cargo: string}
 */
function resolverFirmantesInforme(array $detalle = [], array $decMatriz = []): array {
    $revision = (isset($decMatriz['revision']) && is_array($decMatriz['revision']))
        ? $decMatriz['revision']
        : [];
    if (empty($revision) && !empty($detalle['resultados_json']) && is_string($detalle['resultados_json'])) {
        $decTmp = json_decode($detalle['resultados_json'], true);
        if (is_array($decTmp) && isset($decTmp['revision']) && is_array($decTmp['revision'])) {
            $revision = $decTmp['revision'];
        }
    }

    $usuarioSesion = trim((string)($_SESSION['usuario_nombre'] ?? ''));

    $revCandidatos = [
        trim((string)($revision['usuario_revisor'] ?? '')),
        trim((string)($detalle['revisado_nombre'] ?? '')),
        trim((string)($detalle['usuario_revisor'] ?? '')),
        trim((string)($detalle['aprobado_recepcion_nombre'] ?? '')),
    ];
    $revisadoNombre = '';
    foreach ($revCandidatos as $c) {
        if ($c !== '') {
            $revisadoNombre = $c;
            break;
        }
    }

    $aprCandidatos = [
        trim((string)($revision['usuario_aprobador'] ?? '')),
        trim((string)($detalle['aprobado_nombre'] ?? '')),
        trim((string)($detalle['usuario_aprobador'] ?? '')),
    ];
    $aprobadoNombre = '';
    foreach ($aprCandidatos as $c) {
        if ($c !== '') {
            $aprobadoNombre = $c;
            break;
        }
    }

    // Si solo existe uno de los dos (ej. el mismo supervisor revisó y aprobó), propagarlo;
    // si aún está en vista previa antes de aprobarse, capturar del usuario autenticado en sesión.
    if ($revisadoNombre === '' && $aprobadoNombre !== '') {
        $revisadoNombre = $aprobadoNombre;
    }
    if ($aprobadoNombre === '' && $revisadoNombre !== '') {
        $aprobadoNombre = $revisadoNombre;
    }
    if ($revisadoNombre === '' && $usuarioSesion !== '') {
        $revisadoNombre = $usuarioSesion;
    }
    if ($aprobadoNombre === '' && $usuarioSesion !== '') {
        $aprobadoNombre = $usuarioSesion;
    }

    $cargoRevRaw = trim((string)($revision['cargo_revisor'] ?? ($detalle['revisado_cargo'] ?? '')));
    $cargoAprRaw = trim((string)($revision['cargo_aprobador'] ?? ($detalle['aprobado_cargo'] ?? '')));

    $revisadoCargo = $cargoRevRaw !== '' ? ('Revisado por · ' . $cargoRevRaw) : 'Revisado por';
    $aprobadoCargo = $cargoAprRaw !== '' ? ('Aprobado por · ' . $cargoAprRaw) : 'Aprobado por';

    return [
        'revisado_nombre' => $revisadoNombre !== '' ? $revisadoNombre : 'Pendiente de Revisión',
        'revisado_cargo' => $revisadoCargo,
        'aprobado_nombre' => $aprobadoNombre !== '' ? $aprobadoNombre : 'Pendiente de Aprobación',
        'aprobado_cargo' => $aprobadoCargo,
    ];
}

function resolverMetadatosEnsayo(array $detalle, array $schemaInfo = [], array $metadatosGuardados = []): array {
    // Si metadatosGuardados tiene cliente_nombre, respetarlo; de lo contrario priorizar la figura jurídica de informe (ISO/IEC 17025)
    $clienteNom = !empty($metadatosGuardados['cliente_nombre']) 
        ? $metadatosGuardados['cliente_nombre'] 
        : (!empty($detalle['cliente_informe_nombre']) 
            ? $detalle['cliente_informe_nombre'] 
            : (!empty($detalle['cliente_nombre']) 
                ? $detalle['cliente_nombre'] 
                : (!empty($detalle['nombre_razon_social']) 
                    ? $detalle['nombre_razon_social'] 
                    : ($detalle['atencion_a'] ?? 'Cliente Confidencial (ISO 17025)'))));
    $clienteDir = !empty($metadatosGuardados['cliente_direccion']) ? $metadatosGuardados['cliente_direccion'] : (!empty($detalle['cliente_direccion']) ? $detalle['cliente_direccion'] : (!empty($detalle['direccion']) ? $detalle['direccion'] : ($detalle['direccion_proyecto'] ?? '')));
    $proyectoNom = !empty($metadatosGuardados['proyecto']) ? $metadatosGuardados['proyecto'] : (!empty($detalle['nombre_proyecto']) ? $detalle['nombre_proyecto'] : (!empty($detalle['proyecto']) ? $detalle['proyecto'] : 'Proyecto no especificado'));
    $fechaIngreso = !empty($metadatosGuardados['fecha_ingreso']) ? $metadatosGuardados['fecha_ingreso'] : (!empty($detalle['fecha_ingreso']) ? substr($detalle['fecha_ingreso'], 0, 10) : (!empty($detalle['fecha_recepcion']) ? substr($detalle['fecha_recepcion'], 0, 10) : (!empty($detalle['fecha_hora_llegada_laboratorio']) ? substr($detalle['fecha_hora_llegada_laboratorio'], 0, 10) : (!empty($detalle['fecha_registro_campo']) ? $detalle['fecha_registro_campo'] : substr($detalle['os_created_at'] ?? date('Y-m-d'), 0, 10)))));
    $fechaMuestreo = !empty($metadatosGuardados['fecha_muestreo']) ? $metadatosGuardados['fecha_muestreo'] : (!empty($detalle['fecha_muestreo']) ? substr($detalle['fecha_muestreo'], 0, 10) : (!empty($detalle['pm_fecha_ida']) ? substr($detalle['pm_fecha_ida'], 0, 10) : (!empty($detalle['fecha_hora_toma_muestra']) ? substr($detalle['fecha_hora_toma_muestra'], 0, 10) : date('Y-m-d'))));
    $fechaEjecucion = !empty($metadatosGuardados['fecha_ejecucion']) ? $metadatosGuardados['fecha_ejecucion'] : (!empty($detalle['fecha_ejecucion']) ? substr($detalle['fecha_ejecucion'], 0, 10) : date('Y-m-d'));
    $fechaEmision = !empty($metadatosGuardados['fecha_emision']) ? $metadatosGuardados['fecha_emision'] : (!empty($detalle['fecha_emision']) ? substr($detalle['fecha_emision'], 0, 10) : (!empty($detalle['os_fecha_emision']) ? substr($detalle['os_fecha_emision'], 0, 10) : date('Y-m-d')));

    // Sección 9 Hallazgo #3: La fecha de emisión del informe nunca puede ser anterior a la fecha de ejecución/ensayo
    $fechasCandidatasEjecucion = [
        $fechaEjecucion,
        (string)($metadatosGuardados['fecha_ensayo'] ?? ($detalle['fecha_ensayo'] ?? '')),
        (string)($metadatosGuardados['fecha_finalizacion'] ?? ($detalle['fecha_finalizacion'] ?? '')),
    ];
    if (!empty($detalle['resultados_json']) && is_string($detalle['resultados_json'])) {
        $decResTmp = json_decode($detalle['resultados_json'], true);
        if (is_array($decResTmp)) {
            $metaInRes = isset($decResTmp['metadatos']) && is_array($decResTmp['metadatos']) ? $decResTmp['metadatos'] : [];
            foreach (['fecha_ejecucion', 'fecha_ensayo', 'fecha_finalizacion'] as $kMetaF) {
                if (!empty($metaInRes[$kMetaF])) {
                    $fechasCandidatasEjecucion[] = (string)$metaInRes[$kMetaF];
                }
            }
            $filasInRes = isset($decResTmp['filas']) && is_array($decResTmp['filas'])
                ? $decResTmp['filas']
                : (isset($decResTmp[0]) && is_array($decResTmp[0]) ? $decResTmp : []);
            foreach ($filasInRes as $filaTmp) {
                if (!is_array($filaTmp)) continue;
                foreach ($filaTmp as $colTmp => $valTmp) {
                    if ($valTmp === null || $valTmp === '' || is_array($valTmp)) continue;
                    $colNormTmp = normalizarTextoClavePHP((string)$colTmp);
                    if (in_array($colNormTmp, ['fechadeensayo', 'fechaensayo', 'fechaderuptura', 'fecharuptura', 'fechadefinalizacion', 'fechafinalizacion'], true)) {
                        $fechasCandidatasEjecucion[] = (string)$valTmp;
                    }
                }
            }
        }
    }
    $maxTsEjecucion = false;
    $maxFechaEjecucion = '';
    foreach ($fechasCandidatasEjecucion as $fCand) {
        $fCandStr = trim(substr((string)$fCand, 0, 10));
        if ($fCandStr === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fCandStr)) {
            continue;
        }
        $tsCand = strtotime($fCandStr);
        if ($tsCand !== false && ($maxTsEjecucion === false || $tsCand > $maxTsEjecucion)) {
            $maxTsEjecucion = $tsCand;
            $maxFechaEjecucion = date('Y-m-d', $tsCand);
        }
    }
    $fEmisionNorm = trim(substr((string)$fechaEmision, 0, 10));
    $tsEmision = ($fEmisionNorm !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fEmisionNorm)) ? strtotime($fEmisionNorm) : false;
    if ($tsEmision !== false && $maxTsEjecucion !== false && $maxTsEjecucion > $tsEmision) {
        $fechaEmision = $maxFechaEjecucion;
    }
    $tipoMuestra = !empty($metadatosGuardados['tipo_muestra']) ? $metadatosGuardados['tipo_muestra'] : (!empty($detalle['tipo_muestra']) ? $detalle['tipo_muestra'] : (!empty($detalle['prod_tipo_muestra']) ? $detalle['prod_tipo_muestra'] : (!empty($schemaInfo['tipo_muestra']) ? $schemaInfo['tipo_muestra'] : (!empty($detalle['condiciones_muestra']) ? $detalle['condiciones_muestra'] : (!empty($detalle['naturaleza_muestra']) ? $detalle['naturaleza_muestra'] : 'Especímenes / Muestras')))));
    $muestraTomadaPor = !empty($metadatosGuardados['muestra_tomada_por']) ? $metadatosGuardados['muestra_tomada_por'] : (!empty($detalle['muestra_tomada_por']) ? $detalle['muestra_tomada_por'] : (!empty($detalle['requiere_muestreo']) ? 'Laboratorio - Consultoría y Construcción S.A. CYCSA.' : 'El Cliente y entrega en Laboratorio'));
    $procedimientoMuestreo = !empty($metadatosGuardados['procedimiento_muestreo']) ? $metadatosGuardados['procedimiento_muestreo'] : (!empty($detalle['procedimiento_muestreo']) ? $detalle['procedimiento_muestreo'] : (!empty($detalle['procedimiento']) ? $detalle['procedimiento'] : (!empty($detalle['prod_procedimiento']) ? $detalle['prod_procedimiento'] : (!empty($detalle['formato_procedimiento']) ? $detalle['formato_procedimiento'] : 'Aleatorio Procedimiento A (TD)'))));
    $ubicacion = !empty($metadatosGuardados['ubicacion']) ? $metadatosGuardados['ubicacion'] : (!empty($detalle['ubicacion']) ? $detalle['ubicacion'] : (!empty($detalle['procedencia_punto_muestreo']) ? $detalle['procedencia_punto_muestreo'] : (!empty($detalle['direccion_proyecto']) ? $detalle['direccion_proyecto'] : (!empty($detalle['pm_lugar_muestreo']) ? $detalle['pm_lugar_muestreo'] : 'Sitio de Proyecto'))));
    $ensayadoPor = !empty($metadatosGuardados['ensayado_por']) 
        ? $metadatosGuardados['ensayado_por'] 
        : (!empty($detalle['ensayado_por']) 
            ? $detalle['ensayado_por'] 
            : (!empty($detalle['tecnico_ensayo']) 
                ? $detalle['tecnico_ensayo'] 
                : (!empty($detalle['tecnico_laboratorio']) 
                    ? $detalle['tecnico_laboratorio'] 
                    : (!empty($detalle['usuario_ensayo']) 
                        ? $detalle['usuario_ensayo'] 
                        : (!empty($detalle['usuario_creador']) 
                            ? $detalle['usuario_creador'] 
                            : 'Laboratorio CYCSA')))));
    $ensayoRealizado = !empty($schemaInfo['ensayo_titulo']) ? $schemaInfo['ensayo_titulo'] : (!empty($metadatosGuardados['ensayo_realizado']) ? $metadatosGuardados['ensayo_realizado'] : (!empty($detalle['ensayo_realizado']) ? $detalle['ensayo_realizado'] : ($detalle['descripcion_ensayo'] ?? 'Ensayo de Laboratorio')));
    $metodoMuestreo = !empty($schemaInfo['metodo_muestreo']) ? $schemaInfo['metodo_muestreo'] : (!empty($metadatosGuardados['metodo_muestreo']) ? $metadatosGuardados['metodo_muestreo'] : (!empty($detalle['metodo_muestreo']) ? $detalle['metodo_muestreo'] : (!empty($detalle['norma_astm']) ? $detalle['norma_astm'] : (!empty($detalle['prod_norma_astm']) ? $detalle['prod_norma_astm'] : 'DE-ASTM D6938-23'))));
    $codigoFormato = !empty($schemaInfo['codigo_formato']) ? $schemaInfo['codigo_formato'] : (!empty($detalle['codigo_formato']) ? $detalle['codigo_formato'] : (!empty($detalle['codigo_documento']) ? $detalle['codigo_documento'] : 'CYCSA-RT-FM-22'));
    
    // Normalizar variante normativa CYCSA-RT-FM-22 [A/B/C/F] (V1-R2)
    $descLower = mb_strtolower(($detalle['descripcion_ensayo'] ?? '') . ' ' . ($detalle['archivo_markdown'] ?? '') . ' ' . $tipoMuestra . ' ' . $ensayoRealizado, 'UTF-8');
    if (strpos($codigoFormato, 'RT-FM-22') !== false) {
        if (!preg_match('/V\d+/i', $codigoFormato)) {
            $letraVar = '';
            if (preg_match('/RT-FM-22\s*([A-Za-z])/i', $codigoFormato, $mVar)) {
                $letraVar = strtoupper($mVar[1]);
            }
            if (empty($letraVar)) {
                if (strpos($descLower, 'concreto') !== false || strpos($descLower, 'cilindro') !== false || strpos($descLower, 'flexion') !== false || strpos($descLower, 'compresi') !== false) {
                    $letraVar = 'A';
                } elseif (strpos($descLower, 'compacta') !== false || strpos($descLower, 'dens') !== false || strpos($descLower, 'proctor') !== false || strpos($descLower, 'suelo') !== false || strpos($descLower, 'cono') !== false) {
                    $letraVar = 'B';
                } elseif (strpos($descLower, 'granulo') !== false || strpos($descLower, 'agregado') !== false || strpos($descLower, 'malla') !== false) {
                    $letraVar = 'C';
                } elseif (strpos($descLower, 'asfalto') !== false) {
                    $letraVar = 'F';
                } else {
                    $letraVar = 'A';
                }
            }
            $codigoFormato = "CYCSA-RT-FM-22 {$letraVar} (V1-R2)";
        }
    }

    // B.5 / 1.13: Equipamiento asignado / Densímetro Nuclear (sin fabricar defaults falsos)
    $equipoMarca = trim((string)($metadatosGuardados['equipo_marca'] ?? ($metadatosGuardados['densimetro_marca'] ?? ($detalle['equipo_marca'] ?? ''))));
    $equipoModelo = trim((string)($metadatosGuardados['equipo_modelo'] ?? ($metadatosGuardados['densimetro_modelo'] ?? ($detalle['equipo_modelo'] ?? ''))));
    $equipoSerie = trim((string)($metadatosGuardados['equipo_serie'] ?? ($metadatosGuardados['densimetro_serie'] ?? ($detalle['equipo_serie'] ?? ''))));
    $equipoCodigo = trim((string)($metadatosGuardados['equipo_codigo'] ?? ($metadatosGuardados['densimetro_codigo'] ?? ($detalle['equipo_codigo'] ?? ''))));

    $rawCustomEquipo = trim((string)($metadatosGuardados['muestra_tomada_con_equipo'] ?? ($detalle['muestra_tomada_con_equipo'] ?? '')));
    $tieneEquipoExplicito = ($equipoMarca !== '' || $equipoModelo !== '' || $equipoSerie !== '' || $equipoCodigo !== '');

    $tieneFormatoExplicito = !empty($detalle['archivo_markdown'])
        || !empty($detalle['descripcion_ensayo'])
        || !empty($schemaInfo['codigo_formato'])
        || !empty($schemaInfo['ensayo_titulo']);
    $esFormatoDensimetroOGenerico = (
        !$tieneFormatoExplicito
        || strpos($codigoFormato, 'RT-FM-22 B') !== false
        || strpos($descLower, 'compacta') !== false
        || strpos($descLower, 'dens') !== false
        || strpos($descLower, 'cono') !== false
        || strpos($descLower, 'reemplazo') !== false
    );

    $muestraTomadaConEquipo = '';
    $notaEquipoDensimetro = '';
    if ($rawCustomEquipo !== '') {
        $muestraTomadaConEquipo = $rawCustomEquipo;
        if ($esFormatoDensimetroOGenerico) {
            if (stripos($rawCustomEquipo, 'Nota 1') === 0 || stripos($rawCustomEquipo, 'Muestra tomada con equipo') !== false) {
                $notaEquipoDensimetro = $rawCustomEquipo;
            } else {
                $notaEquipoDensimetro = "Nota 1: Muestra tomada con equipo {$rawCustomEquipo}";
            }
        }
    } elseif ($tieneEquipoExplicito && $esFormatoDensimetroOGenerico) {
        $partesEq = [];
        if ($equipoMarca !== '') {
            $partesEq[] = $equipoMarca;
        }
        if ($equipoModelo !== '') {
            $partesEq[] = "Modelo: {$equipoModelo}";
        }
        $bloqueNs = trim(($equipoSerie !== '' ? "N/S : {$equipoSerie}" : '') . ($equipoCodigo !== '' ? " {$equipoCodigo}" : ''));
        if ($bloqueNs !== '') {
            $partesEq[] = $bloqueNs;
        }
        $muestraTomadaConEquipo = implode(', ', $partesEq);
        if ($muestraTomadaConEquipo !== '') {
            $notaEquipoDensimetro = "Nota 1: Muestra tomada con equipo {$muestraTomadaConEquipo}";
        }
    }

    $normaTecnica = !empty($schemaInfo['norma'])
        ? $schemaInfo['norma']
        : (!empty($detalle['norma_astm'])
            ? $detalle['norma_astm']
            : (!empty($metadatosGuardados['norma_tecnica']) ? $metadatosGuardados['norma_tecnica'] : $metodoMuestreo));

    $logoAcreditacionOficial = obtenerLogoAcreditacionOficialUrl();
    $esAcreditadoPorDefecto = esEnsayoAcreditadoPorDefecto($detalle, $schemaInfo);
    $idDetalleActual = (int)($detalle['id_detalle'] ?? $detalle['id'] ?? 0);
    $hojaEsAcreditado = null;
    $mapaAcredProductos = null;

    if (array_key_exists('hoja_acreditacion_productos', $detalle) && is_array($detalle['hoja_acreditacion_productos'])) {
        $mapaAcredProductos = $detalle['hoja_acreditacion_productos'];
    } elseif (!empty($detalle['hoja_acreditacion_productos_json']) && is_string($detalle['hoja_acreditacion_productos_json'])) {
        $decMapaAcred = json_decode($detalle['hoja_acreditacion_productos_json'], true);
        if (is_array($decMapaAcred)) {
            $mapaAcredProductos = $decMapaAcred;
        }
    } elseif (!empty($detalle['acreditacion_productos_json']) && is_string($detalle['acreditacion_productos_json'])) {
        $decMapaAcred = json_decode($detalle['acreditacion_productos_json'], true);
        if (is_array($decMapaAcred)) {
            $mapaAcredProductos = $decMapaAcred;
        }
    }

    if (array_key_exists('hoja_es_acreditado', $detalle) && $detalle['hoja_es_acreditado'] !== null && $detalle['hoja_es_acreditado'] !== '') {
        $hojaEsAcreditado = ((int)$detalle['hoja_es_acreditado'] === 1) ? 1 : 0;
    } elseif (array_key_exists('es_acreditado', $detalle) && $detalle['es_acreditado'] !== null && $detalle['es_acreditado'] !== '') {
        $hojaEsAcreditado = ((int)$detalle['es_acreditado'] === 1) ? 1 : 0;
    }

    // Fallback desde BD cuando no se hidrató explícitamente la decisión de RT-FM-13 en $detalle
    $necesitaConsultaHojaAcred = !empty($detalle['id_hoja'])
        && $mapaAcredProductos === null
        && !array_key_exists('hoja_acreditacion_productos_json', $detalle)
        && !array_key_exists('hoja_acreditacion_productos', $detalle)
        && ($hojaEsAcreditado === null || $idDetalleActual > 0);
    if ($necesitaConsultaHojaAcred && class_exists('Cycsa\\Nucleo\\Conexion')) {
        try {
            $dbAcred = \Cycsa\Nucleo\Conexion::obtenerInstancia();
            $stAcred = $dbAcred->prepare("SELECT es_acreditado, acreditacion_productos_json FROM hojas_solicitud WHERE id = ? LIMIT 1");
            $stAcred->execute([(int)$detalle['id_hoja']]);
            $rowAcredDb = $stAcred->fetch(\PDO::FETCH_ASSOC);
            if (is_array($rowAcredDb)) {
                if (!empty($rowAcredDb['acreditacion_productos_json'])) {
                    $decDbMapa = json_decode((string)$rowAcredDb['acreditacion_productos_json'], true);
                    if (is_array($decDbMapa)) {
                        $mapaAcredProductos = $decDbMapa;
                    }
                }
                if ($hojaEsAcreditado === null && array_key_exists('es_acreditado', $rowAcredDb) && $rowAcredDb['es_acreditado'] !== null && $rowAcredDb['es_acreditado'] !== '') {
                    $hojaEsAcreditado = ((int)$rowAcredDb['es_acreditado'] === 1) ? 1 : 0;
                }
            }
        } catch (\Throwable $e) {
            // Fallback silencioso si la tabla/columna no existe en un entorno de prueba mínimo
        }
    }

    // Prioridad 1: Decisión individual por producto/ensayo (id_detalle) elegida en RT-FM-13
    if ($idDetalleActual > 0 && is_array($mapaAcredProductos)) {
        $keyStr = (string)$idDetalleActual;
        if (array_key_exists($keyStr, $mapaAcredProductos)) {
            $hojaEsAcreditado = ((int)$mapaAcredProductos[$keyStr] === 1) ? 1 : 0;
        } elseif (array_key_exists($idDetalleActual, $mapaAcredProductos)) {
            $hojaEsAcreditado = ((int)$mapaAcredProductos[$idDetalleActual] === 1) ? 1 : 0;
        }
    }

    $acreditacionDesactivadaExplicitamente = (
        (array_key_exists('acreditacion_activa', $metadatosGuardados) && ($metadatosGuardados['acreditacion_activa'] === false || $metadatosGuardados['acreditacion_activa'] === 0 || $metadatosGuardados['acreditacion_activa'] === '0'))
        || (array_key_exists('logo_acreditacion', $metadatosGuardados) && trim((string)$metadatosGuardados['logo_acreditacion']) === '')
    );

    // Regla operativa CYCSA: la decisión tomada en la Hoja de Solicitud (RT-FM-13) define
    // si el informe sale en formato Acreditado (con sello PJLA #134013) o en formato clásico No Acreditado (sin sello).
    if ($hojaEsAcreditado === 1) {
        $esAcreditadoPorDefecto = true;
        $logoAcreditacion = !empty($metadatosGuardados['logo_acreditacion'])
            ? trim((string)$metadatosGuardados['logo_acreditacion'])
            : $logoAcreditacionOficial;
    } elseif ($hojaEsAcreditado === 0) {
        $esAcreditadoPorDefecto = false;
        $logoAcreditacion = '';
    } elseif (!empty($metadatosGuardados['logo_acreditacion'])) {
        $logoAcreditacion = trim((string)$metadatosGuardados['logo_acreditacion']);
    } elseif ($acreditacionDesactivadaExplicitamente) {
        $logoAcreditacion = '';
    } elseif (!empty($metadatosGuardados['acreditacion_activa'])) {
        $logoAcreditacion = $logoAcreditacionOficial;
    } elseif (!empty($detalle['logo_acreditacion'])) {
        $logoAcreditacion = trim((string)$detalle['logo_acreditacion']);
    } elseif ($esAcreditadoPorDefecto) {
        $logoAcreditacion = $logoAcreditacionOficial;
    } else {
        $logoAcreditacion = '';
    }
    $notaAditivos = trim((string)($metadatosGuardados['nota_aditivos'] ?? ($detalle['nota_aditivos'] ?? '')));
    $observacionesPendientes = trim((string)($metadatosGuardados['observaciones_pendientes'] ?? ($detalle['observaciones_pendientes'] ?? '')));
    $disclaimerPersonalizado = array_key_exists('disclaimer_personalizado', $metadatosGuardados)
        ? trim((string)$metadatosGuardados['disclaimer_personalizado'])
        : null;
    $notasPersonalizadasFlag = !empty($metadatosGuardados['notas_informe_personalizadas'])
        || array_key_exists('notas_informe', $metadatosGuardados);
    $notasInformeGuardadas = [];
    if (array_key_exists('notas_informe', $metadatosGuardados)) {
        $rawNotas = $metadatosGuardados['notas_informe'];
        if (is_string($rawNotas)) {
            $rawNotas = preg_split('/\r\n|\r|\n/', $rawNotas) ?: [];
        }
        if (is_array($rawNotas)) {
            foreach ($rawNotas as $nLine) {
                $nTrim = trim((string)$nLine);
                if ($nTrim !== '') {
                    $notasInformeGuardadas[] = $nTrim;
                }
            }
        }
    }

    $rawColsAst = $metadatosGuardados['columnas_asterisco'] ?? ($detalle['columnas_asterisco'] ?? []);
    $columnasAsterisco = [];
    if (is_string($rawColsAst) && trim($rawColsAst) !== '') {
        foreach (explode(',', $rawColsAst) as $ca) {
            $ca = trim($ca);
            if ($ca !== '') {
                $columnasAsterisco[] = $ca;
            }
        }
    } elseif (is_array($rawColsAst)) {
        foreach ($rawColsAst as $ca) {
            if (is_string($ca) && trim($ca) !== '') {
                $columnasAsterisco[] = trim($ca);
            }
        }
    }

    $rawMapaAst = $metadatosGuardados['columnas_asteriscos_mapa'] ?? ($detalle['columnas_asteriscos_mapa'] ?? []);
    $columnasAsteriscosMapa = sanitizarMapaAsteriscosColumnas($rawMapaAst);

    return [
        'cliente_nombre' => $clienteNom,
        'cliente_direccion' => $clienteDir,
        'proyecto' => $proyectoNom,
        'fecha_ingreso' => $fechaIngreso,
        'fecha_muestreo' => $fechaMuestreo,
        'fecha_ejecucion' => $fechaEjecucion,
        'fecha_emision' => $fechaEmision,
        'tipo_muestra' => $tipoMuestra,
        'muestra_tomada_por' => $muestraTomadaPor,
        'procedimiento_muestreo' => $procedimientoMuestreo,
        'ubicacion' => $ubicacion,
        'ensayado_por' => $ensayadoPor,
        'ensayo_realizado' => $ensayoRealizado,
        'metodo_muestreo' => $metodoMuestreo,
        'norma_tecnica' => $normaTecnica,
        'codigo_formato' => $codigoFormato,
        'logo_acreditacion' => $logoAcreditacion,
        'logo_acreditacion_oficial' => $logoAcreditacionOficial,
        'acreditado_por_defecto' => $esAcreditadoPorDefecto,
        'hoja_es_acreditado' => $hojaEsAcreditado,
        'acreditacion_activa' => ($logoAcreditacion !== ''),
        'muestra_tomada_con_equipo' => $muestraTomadaConEquipo,
        'equipo_marca' => $equipoMarca,
        'equipo_modelo' => $equipoModelo,
        'equipo_serie' => $equipoSerie,
        'equipo_codigo' => $equipoCodigo,
        'nota_equipo_densimetro' => $notaEquipoDensimetro,
        'nota_aditivos' => $notaAditivos,
        'observaciones_pendientes' => $observacionesPendientes,
        'columnas_asterisco' => $columnasAsterisco,
        'columnas_asteriscos_mapa' => $columnasAsteriscosMapa,
        'disclaimer_personalizado' => $disclaimerPersonalizado,
        'notas_informe' => $notasInformeGuardadas,
        'notas_informe_personalizadas' => $notasPersonalizadasFlag,
    ];
}

/**
 * Sanitiza un mapa asociativo de asteriscos por columna: ['Columna' => '*' | '**'].
 */
function sanitizarMapaAsteriscosColumnas($raw): array {
    if (is_string($raw) && trim($raw) !== '') {
        $dec = json_decode($raw, true);
        $raw = is_array($dec) ? $dec : [];
    }
    if (!is_array($raw)) {
        return [];
    }
    $limpio = [];
    foreach ($raw as $col => $marca) {
        $colTrim = trim((string)$col);
        $marcaTrim = trim((string)$marca);
        if ($colTrim !== '' && ($marcaTrim === '*' || $marcaTrim === '**')) {
            $limpio[$colTrim] = $marcaTrim;
        }
    }
    return $limpio;
}

/**
 * Resuelve el mapa efectivo de asteriscos por columna combinando:
 * - columnas_asteriscos_mapa (preferente: '*' o '**' como prefijo en encabezado y en cada celda, estilo InformeEnsayoBase.pdf)
 * - columnas_asterisco (legado: '*' como sufijo en encabezado cuando la columna no está en columnas_asteriscos_mapa)
 */
function resolverMapaAsteriscosColumnas(array $metadatos): array {
    $mapaRaw = sanitizarMapaAsteriscosColumnas($metadatos['columnas_asteriscos_mapa'] ?? []);
    $mapaNorm = [];
    foreach ($mapaRaw as $col => $marca) {
        $norm = normalizarTextoClavePHP($col);
        if ($norm !== '') {
            $mapaNorm[$norm] = $marca;
        }
    }

    $legacyNorm = [];
    $rawLegacy = $metadatos['columnas_asterisco'] ?? [];
    if (is_string($rawLegacy) && trim($rawLegacy) !== '') {
        $rawLegacy = array_map('trim', explode(',', $rawLegacy));
    }
    if (is_array($rawLegacy)) {
        foreach ($rawLegacy as $cAst) {
            $norm = normalizarTextoClavePHP((string)$cAst);
            if ($norm !== '' && !isset($mapaNorm[$norm])) {
                $legacyNorm[$norm] = true;
            }
        }
    }

    return [
        'mapa' => $mapaNorm,
        'mapa_raw' => $mapaRaw,
        'legacy' => $legacyNorm,
    ];
}

/**
 * Devuelve la marca de asterisco activa para una columna concreta:
 * ['marca' => '' | '*' | '**', 'estilo' => 'none' | 'prefijo' | 'legacy_sufijo']
 */
function obtenerMarcaAsteriscoColumna(string $colLabel, array $mapaAsteriscos): array {
    $norm = normalizarTextoClavePHP($colLabel);
    if ($norm !== '' && isset($mapaAsteriscos['mapa'][$norm])) {
        return [
            'marca' => (string)$mapaAsteriscos['mapa'][$norm],
            'estilo' => 'prefijo',
        ];
    }
    if ($norm !== '' && !empty($mapaAsteriscos['legacy'][$norm])) {
        return [
            'marca' => '*',
            'estilo' => 'legacy_sufijo',
        ];
    }
    return [
        'marca' => '',
        'estilo' => 'none',
    ];
}

/**
 * Aplica la marca de asterisco al encabezado de columna según su configuración.
 */
function formatearEncabezadoConAsterisco(string $colLabel, array $mapaAsteriscos): string {
    $info = obtenerMarcaAsteriscoColumna($colLabel, $mapaAsteriscos);
    if ($info['estilo'] === 'prefijo' && $info['marca'] !== '') {
        $sinPrefijo = ltrim((string)preg_replace('/^\*+\s*/u', '', trim($colLabel)));
        return $info['marca'] . ' ' . $sinPrefijo;
    }
    if ($info['estilo'] === 'legacy_sufijo' && !str_contains($colLabel, '*')) {
        return $colLabel . ' *';
    }
    return $colLabel;
}

/**
 * Aplica el prefijo de asterisco ('* ' o '** ') al valor de una celda si toda la columna está marcada.
 */
function formatearValorCeldaConAsterisco(string $valor, string $colLabel, array $mapaAsteriscos): string {
    $info = obtenerMarcaAsteriscoColumna($colLabel, $mapaAsteriscos);
    if ($info['estilo'] !== 'prefijo' || $info['marca'] === '') {
        return $valor;
    }
    $trimmed = trim($valor);
    if ($trimmed === '' || $trimmed === '—' || $trimmed === '-') {
        return $valor;
    }
    $sinPrefijo = ltrim((string)preg_replace('/^\*+\s*/u', '', $trimmed));
    if ($sinPrefijo === '') {
        return $valor;
    }
    return $info['marca'] . ' ' . $sinPrefijo;
}

/**
 * Genera el código institucional oficial del informe de ensayo conforme a la regla CYCSA:
 * - Consecutivos: CYCSA-INF-[TIPO]-[DESDE]-[HASTA]-[AÑO] (ej. CYCSA-INF-MS-0001-0005-26)
 * - No consecutivos: CYCSA-INF-[TIPO]-[NUM1], [NUM2], [NUM3]-[AÑO] (ej. CYCSA-INF-MS-0001, 0005, 0007, 0009-26)
 * - Muestra única: CYCSA-INF-[TIPO]-[NUM]-[AÑO] (ej. CYCSA-INF-MS-0001-26)
 * Detecta prefijos MS (Muestra Suelo / Simple) y MC (Muestra Concreto / Campo) y año de dos dígitos.
 */
function generarCodigoInformeEnsayo($datosMuestrasOFilas = [], ?string $fechaRef = null, ?string $tipoMuestra = null, ?string $codigoOS = null): string {
    $codigos = [];

    if (is_string($datosMuestrasOFilas)) {
        $dec = json_decode($datosMuestrasOFilas, true);
        if (is_array($dec)) {
            $datosMuestrasOFilas = $dec['filas'] ?? $dec;
        } else {
            $datosMuestrasOFilas = [$datosMuestrasOFilas];
        }
    }

    if (is_array($datosMuestrasOFilas)) {
        if (isset($datosMuestrasOFilas['filas']) && is_array($datosMuestrasOFilas['filas'])) {
            $datosMuestrasOFilas = $datosMuestrasOFilas['filas'];
        }
        foreach ($datosMuestrasOFilas as $item) {
            if (is_string($item)) {
                $codigos[] = trim($item);
            } elseif (is_array($item)) {
                $posibles = [
                    $item['codigo_lab'] ?? null,
                    $item['codigo_muestra'] ?? null,
                    $item['Código laboratorio'] ?? null,
                    $item['Codigo laboratorio'] ?? null,
                    $item['codigo_laboratorio'] ?? null,
                    $item['Nombre muestra'] ?? null,
                    $item['codigo_campo'] ?? null,
                ];
                $encontrado = false;
                foreach ($posibles as $val) {
                    if (!empty($val) && is_string($val)) {
                        if (preg_match('/(?:MS|MC)[-_]\d+/i', $val)) {
                            $codigos[] = trim($val);
                            $encontrado = true;
                            break;
                        }
                    }
                }
                if (!$encontrado) {
                    $codigoDirecto = $item['Código laboratorio'] ?? ($item['codigo_lab'] ?? ($item['codigo_muestra'] ?? null));
                    if (!empty($codigoDirecto) && is_string($codigoDirecto)) {
                        $codigos[] = trim($codigoDirecto);
                    }
                }
            }
        }
    }

    $anioRef = '26';
    if (!empty($fechaRef) && strtotime($fechaRef) !== false) {
        $anioRef = date('y', strtotime($fechaRef));
    } else {
        $anioRef = date('y');
    }

    $prefijoDefault = 'MS';
    if (!empty($tipoMuestra)) {
        $tipoLower = strtolower($tipoMuestra);
        if (strpos($tipoLower, 'concreto') !== false || strpos($tipoLower, 'cilindro') !== false || strpos($tipoLower, 'vigueta') !== false || strpos($tipoLower, 'nucleo') !== false || strpos($tipoLower, 'mortero') !== false) {
            $prefijoDefault = 'MC';
        }
    }

    $grupos = [];
    foreach ($codigos as $cod) {
        if (preg_match('/([A-Za-z]{2,3})[-_](\d+)(?:[-_](\d{2,4}))?/i', $cod, $matches)) {
            $pref = strtoupper($matches[1]);
            $num = (int)$matches[2];
            $anio = !empty($matches[3]) ? substr($matches[3], -2) : $anioRef;
            $grupos[$pref][$anio][] = $num;
        } elseif (preg_match('/^\D*(\d+)\D*$/', $cod, $matches)) {
            $numSecuencia = (int)$matches[1];
            if (!empty($codigoOS) && preg_match('/(?:OS-)?(?:\d{4}-)?(\d+)/i', $codigoOS, $mOS)) {
                $baseOsNum = (int)$mOS[1];
                $grupos[$prefijoDefault][$anioRef][] = $baseOsNum;
            } else {
                $grupos[$prefijoDefault][$anioRef][] = $numSecuencia;
            }
        }
    }

    if (empty($grupos)) {
        $corr = '0001';
        if (!empty($codigoOS) && preg_match('/(?:OS-)?(?:\d{4}-)?(\d+)/i', $codigoOS, $mOS)) {
            $corr = sprintf("%04d", (int)$mOS[1]);
        }
        return "CYCSA-INF-{$prefijoDefault}-{$corr}-{$anioRef}";
    }

    $bloquesInforme = [];
    foreach ($grupos as $pref => $anios) {
        foreach ($anios as $anio => $numeros) {
            $numeros = array_values(array_unique($numeros));
            sort($numeros, SORT_NUMERIC);
            $total = count($numeros);

            if ($total === 0) {
                continue;
            }

            if ($total === 1) {
                $numStr = sprintf('%04d', $numeros[0]);
                $bloquesInforme[] = "CYCSA-INF-{$pref}-{$numStr}-{$anio}";
                continue;
            }

            $esConsecutivo = true;
            for ($i = 0; $i < $total - 1; $i++) {
                if ($numeros[$i + 1] !== $numeros[$i] + 1) {
                    $esConsecutivo = false;
                    break;
                }
            }

            if ($esConsecutivo) {
                $desdeStr = sprintf('%04d', $numeros[0]);
                $hastaStr = sprintf('%04d', $numeros[$total - 1]);
                $bloquesInforme[] = "CYCSA-INF-{$pref}-{$desdeStr}-{$hastaStr}-{$anio}";
            } else {
                $numsStr = array_map(static fn($n) => sprintf('%04d', $n), $numeros);
                $lista = implode(', ', $numsStr);
                $bloquesInforme[] = "CYCSA-INF-{$pref}-{$lista}-{$anio}";
            }
        }
    }

    return !empty($bloquesInforme) ? implode(' / ', $bloquesInforme) : "CYCSA-INF-{$prefijoDefault}-0001-{$anioRef}";
}

/**
 * Genera el contenido binario de la Matriz Técnica Oficial de Resultados en formato PDF (Letter Landscape) usando Dompdf,
 * incorporando el membrete oficial horizontal CYCSA, tabla de metadatos, banner de procedimiento y norma ASTM,
 * tabla de resultados técnicos calculados, notas de acreditación ISO/IEC 17025, firmas de responsabilidad técnica
 * y numeración protegida oficial.
 *
 * @param array $detalle Registro de cotizacion_detalles con datos de la O/S y cliente
 * @param array $muestrasSeteadas Muestras por defecto si la matriz aún no tiene resultados (opcional)
 * @param array $columnas Nombres de columnas de ensayo (opcional)
 * @param string $formatosSchemaJson Contenido JSON de esquemas normativos (opcional)
 * @return string Bytes binarios del PDF generado
 */
/**
 * Divide las filas de resultados de un informe oficial RT-FM-22 en páginas limpias
 * respetando membrete, tabla de metadatos en página 1, notas/disclaimer + última línea
 * y zona de firmas al cierre, sin recortar ni encimar muestras.
 *
 * @param array<int, array<string, mixed>> $filas
 * @param bool $esVertical
 * @param int $cantidadNotas
 * @return array<int, array{pagina: int, total_paginas: int, offset_inicio: int, filas: array<int, array<string, mixed>>, es_primera: bool, es_ultima: bool}>
 */
function paginarFilasInformeOficial(array $filas, bool $esVertical = false, int $cantidadNotas = 0): array {
    $filas = array_values($filas);
    $total = count($filas);

    $ajusteNotas = (int)floor(max(0, $cantidadNotas - 3) / 2);
    $capUnica = $esVertical ? max(12, 18 - $ajusteNotas) : max(7, 10 - $ajusteNotas);
    $capPrimera = $esVertical ? 20 : 12;
    $capMedia = $esVertical ? 26 : 16;
    $capUltima = $esVertical ? max(14, 20 - $ajusteNotas) : max(8, 12 - $ajusteNotas);

    if ($total <= $capUnica) {
        return [[
            'pagina' => 1,
            'total_paginas' => 1,
            'offset_inicio' => 0,
            'filas' => $filas,
            'es_primera' => true,
            'es_ultima' => true,
        ]];
    }

    $chunks = [];
    $cursor = 0;

    // Página 1 (lleva metadatos completos + thead, sin notas/firmas al cierre)
    $tomarP1 = min($capPrimera, $total);
    $chunks[] = [
        'offset_inicio' => 0,
        'filas' => array_slice($filas, 0, $tomarP1),
    ];
    $cursor = $tomarP1;

    // Páginas siguientes (continuación compacta + thead repetido)
    while ($cursor < $total) {
        $restantes = $total - $cursor;
        if ($restantes <= $capUltima) {
            $chunks[] = [
                'offset_inicio' => $cursor,
                'filas' => array_slice($filas, $cursor, $restantes),
            ];
            $cursor = $total;
            break;
        }
        // Si cabe en una página intermedia pero excede el espacio de última página (con notas/firmas),
        // repartir de manera equilibrada en 2 hojas finales para evitar una última hoja con 1 sola fila huérfana.
        if ($restantes <= $capMedia) {
            $mitad = (int)ceil($restantes / 2);
            $chunks[] = [
                'offset_inicio' => $cursor,
                'filas' => array_slice($filas, $cursor, $mitad),
            ];
            $cursor += $mitad;
            continue;
        }
        $chunks[] = [
            'offset_inicio' => $cursor,
            'filas' => array_slice($filas, $cursor, $capMedia),
        ];
        $cursor += $capMedia;
    }

    $totalPaginas = count($chunks);
    $paginas = [];
    foreach ($chunks as $idx => $ch) {
        $numPag = $idx + 1;
        $paginas[] = [
            'pagina' => $numPag,
            'total_paginas' => $totalPaginas,
            'offset_inicio' => (int)$ch['offset_inicio'],
            'filas' => $ch['filas'],
            'es_primera' => ($numPag === 1),
            'es_ultima' => ($numPag === $totalPaginas),
        ];
    }
    return $paginas;
}

function generarMatrizTecnicaPDF(array $detalle, array $muestrasSeteadas = [], array $columnas = [], string $formatosSchemaJson = '', array $opcionesPdf = []): string {
    $sinLogo = !empty($opcionesPdf['sin_logo']);
    $sinLogoAcreditacion = !empty($opcionesPdf['sin_logo_acreditacion']);

    $options = new Options();
    $options->set('isHtml5ParserEnabled', true);
    $options->set('isRemoteEnabled', false);
    $options->set('tempDir', dirname(__DIR__, 2) . '/storage/cache');
    $options->set('fontCache', dirname(__DIR__, 2) . '/storage/cache');
    $dompdf = new Dompdf($options);

    $archivoMd = !empty($detalle['archivo_markdown']) ? $detalle['archivo_markdown'] : resolverArchivoMarkdownEnsayo($detalle);
    $detalle['archivo_markdown'] = $archivoMd;
    $schemaInfo = obtenerEsquemaPlantillaEnsayo($archivoMd, isset($detalle['formato_id']) ? (int)$detalle['formato_id'] : null);

    $orientacion = !empty($detalle['orientacion']) 
        ? strtolower(trim((string)$detalle['orientacion'])) 
        : (!empty($schemaInfo['orientacion']) ? strtolower(trim((string)$schemaInfo['orientacion'])) : 'horizontal');

    if ($orientacion === 'vertical') {
        $bgPath = dirname(__DIR__, 2) . '/publico/img/hoja_membretada_vertical.jpg';
        if (!file_exists($bgPath)) {
            $bgPath = dirname(__DIR__, 2) . '/publico/img/hoja_vertical.jpg';
        }
        $pageSizeMm = '215.9mm 279.4mm';
        $zonaCuerpoBottom = '34mm';
    } else {
        $bgPath = dirname(__DIR__, 2) . '/publico/img/hoja_membretada_horizontal.jpg';
        if (!file_exists($bgPath)) {
            $bgPath = dirname(__DIR__, 2) . '/publico/img/hoja_horizontal.jpg';
        }
        $pageSizeMm = '279.4mm 215.9mm';
        $zonaCuerpoBottom = '32mm';
    }
    $bgBase64 = (!$sinLogo && file_exists($bgPath)) ? base64_encode(file_get_contents($bgPath)) : '';

    $codigoFormatoOficial = !empty($schemaInfo['codigo_formato']) ? $schemaInfo['codigo_formato'] : (!empty($detalle['codigo_documento']) ? $detalle['codigo_documento'] : 'CYCSA-RT-FM-22');
    $ensayoTituloOficial = !empty($schemaInfo['ensayo_titulo']) ? $schemaInfo['ensayo_titulo'] : ($detalle['descripcion_ensayo'] ?? 'Ensayo de Laboratorio');
    $metodoMuestreoOficial = !empty($schemaInfo['metodo_muestreo']) ? $schemaInfo['metodo_muestreo'] : (!empty($detalle['norma_astm']) ? $detalle['norma_astm'] : 'Norma ASTM / AASHTO Oficial');
    $tipoMuestraOficial = !empty($schemaInfo['tipo_muestra']) ? $schemaInfo['tipo_muestra'] : 'Especímenes / Muestras';
    $colMethods = $schemaInfo['column_methods'] ?? [];

    $disclaimerOficial = !empty($schemaInfo['disclaimer']) ? $schemaInfo['disclaimer'] : 'Consultoría y Construcción SA.CYCSA es responsable únicamente de la exactitud de los resultados realizados en las muestras recibidas y tomadas en campo. No se debe de reproducir este informe de ensayo sin la aprobación formal de Consultoría y Construcción SA. CYCSA. ** Información Proporcionada por el cliente y está fuera del alcance de la acreditación.';
    $notasOficiales = !empty($schemaInfo['notas']) && is_array($schemaInfo['notas']) ? $schemaInfo['notas'] : [];

    if (!array_key_exists('notas', $schemaInfo) && !empty($archivoMd)) {
        $rutaMdFallback = dirname(__DIR__, 2) . '/database/ensayos/' . $archivoMd;
        if (!file_exists($rutaMdFallback)) {
            $archSin = strtr(utf8_decode($archivoMd), utf8_decode('àáâãäçèéêëìíîïñòóôõöùúûüýÿÀÁÂÃÄÇÈÉÊËÌÍÎÏÑÒÓÔÕÖÙÚÛÜÝ'), 'aaaaaceeeeiiiinooooouuuuyyAAAAACEEEEIIIINOOOOOUUUUY');
            $rutaMdFallback = dirname(__DIR__, 2) . '/database/ensayos/' . $archSin;
        }
        if (file_exists($rutaMdFallback)) {
            $mdLines = file($rutaMdFallback, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            $collectingFallback = false;
            foreach ($mdLines as $lineaMd) {
                $lineaMd = trim($lineaMd);
                if (stripos($lineaMd, 'Consultoría y Construcción SA') !== false && stripos($lineaMd, 'es responsable únicamente') !== false) {
                    $disclaimerOficial = $lineaMd;
                    $collectingFallback = true;
                    continue;
                }
                if ($collectingFallback) {
                    if (preg_match('/^[-#]{2,}|Última Línea|Ing\.|Página/i', $lineaMd)) {
                        break;
                    }
                    if (!empty($lineaMd)) {
                        $partsFallback = preg_split('/(?<=[^\s])\s+(?=Nota(?:\s*\d+)?\s*:)/iu', $lineaMd);
                        foreach ($partsFallback as $pf) {
                            $pf = trim(preg_replace('/[-#]+$/', '', trim($pf)));
                            if (!empty($pf)) {
                                $notasOficiales[] = $pf;
                            }
                        }
                    }
                }
            }
        }
    }

    $columnas = !empty($schemaInfo['columns']) ? $schemaInfo['columns'] : $columnas;
    if (empty($schemaInfo['columns']) && (empty($columnas) || count($columnas) <= 6)) {
        $descLower = mb_strtolower(($detalle['descripcion_ensayo'] ?? '') . ' ' . $archivoMd, 'UTF-8');
        if (strpos($descLower, 'concreto') !== false || strpos($descLower, 'cilindro') !== false || strpos($descLower, 'compresi') !== false) {
            $columnas = [
                "Código laboratorio", "Nombre muestra", "Área (in²)", "Reven. (in)", "Reven. (cm)",
                "Temp. (°C)", "Carga (lb)", "Peso Volumétrico (kg/m³)", "Diseño de concreto (lb/in²)",
                "R. Compresión (lb/in²)", "R. Compresión (kg/cm²)", "Fecha de Fabricación", "Fecha de Ensayo", "Edad (Días)"
            ];
        } elseif (empty($columnas)) {
            $columnas = ["Código laboratorio", "Nombre muestra", "Área (in²)", "Carga (lb)", "R. Compresión (lb/in²)", "R. Compresión (kg/cm²)"];
        }
    }

    $resultados = [];
    $metadatosGuardados = [];
    if (!empty($detalle['resultados_json'])) {
        $decoded = json_decode($detalle['resultados_json'], true) ?: [];
        if (is_array($decoded)) {
            if (isset($decoded['filas']) && is_array($decoded['filas'])) {
                $resultados = $decoded['filas'];
                $metadatosGuardados = (isset($decoded['metadatos']) && is_array($decoded['metadatos'])) ? $decoded['metadatos'] : [];
            } elseif (isset($decoded['metadatos']) && is_array($decoded['metadatos'])) {
                $metadatosGuardados = $decoded['metadatos'];
                $resultados = [];
            } elseif (function_exists('array_is_list') ? array_is_list($decoded) : ($decoded === [] || array_keys($decoded) === range(0, count($decoded) - 1))) {
                $resultados = $decoded;
            } else {
                $sonClavesNumericas = true;
                foreach (array_keys($decoded) as $k) {
                    if (!is_numeric($k)) {
                        $sonClavesNumericas = false;
                        break;
                    }
                }
                $resultados = $sonClavesNumericas ? array_values($decoded) : [];
            }
        }
    }

    $resultados = filtrarFilasPublicasMatriz($resultados);
    $metaOficial = resolverMetadatosEnsayo($detalle, $schemaInfo, $metadatosGuardados);

    if (array_key_exists('disclaimer_personalizado', $metaOficial) && $metaOficial['disclaimer_personalizado'] !== null) {
        $disclaimerOficial = (string)$metaOficial['disclaimer_personalizado'];
    }
    if (!empty($metaOficial['notas_informe_personalizadas'])) {
        $notasOficiales = is_array($metaOficial['notas_informe'] ?? null) ? $metaOficial['notas_informe'] : [];
    }

    $codigoFormatoOficial = $metaOficial['codigo_formato'];
    $codigoFormatoOficial = htmlspecialchars($codigoFormatoOficial, ENT_QUOTES, 'UTF-8');
    $tituloInforme = htmlspecialchars($schemaInfo['titulo_informe'] ?? 'INFORME DE ENSAYO', ENT_QUOTES, 'UTF-8');
    $subtituloLaboratorio = htmlspecialchars($schemaInfo['subtitulo_laboratorio'] ?? 'Laboratorio de Ensayos y Control de Calidad', ENT_QUOTES, 'UTF-8');
    $normaOficial = htmlspecialchars($schemaInfo['norma'] ?? ($detalle['norma_astm'] ?? ''), ENT_QUOTES, 'UTF-8');
    $ensayoTituloOficial = $metaOficial['ensayo_realizado'];
    $metodoMuestreoOficial = $metaOficial['metodo_muestreo'];
    $tipoMuestraOficial = $metaOficial['tipo_muestra'];

    $clienteNom = htmlspecialchars($metaOficial['cliente_nombre'], ENT_QUOTES, 'UTF-8');
    $clienteDir = htmlspecialchars($metaOficial['cliente_direccion'], ENT_QUOTES, 'UTF-8');
    $proyNom = htmlspecialchars($metaOficial['proyecto'], ENT_QUOTES, 'UTF-8');
    $fechaIngreso = htmlspecialchars($metaOficial['fecha_ingreso'], ENT_QUOTES, 'UTF-8');
    $fechaMuestreo = htmlspecialchars($metaOficial['fecha_muestreo'], ENT_QUOTES, 'UTF-8');
    $fechaEjecucion = htmlspecialchars($metaOficial['fecha_ejecucion'], ENT_QUOTES, 'UTF-8');
    $fechaEmision = htmlspecialchars($metaOficial['fecha_emision'], ENT_QUOTES, 'UTF-8');
    $muestraTomadaPor = htmlspecialchars($metaOficial['muestra_tomada_por'], ENT_QUOTES, 'UTF-8');
    $procedimientoMuestreo = htmlspecialchars($metaOficial['procedimiento_muestreo'], ENT_QUOTES, 'UTF-8');
    $ubicacion = htmlspecialchars($metaOficial['ubicacion'], ENT_QUOTES, 'UTF-8');
    $ensayoRealizado = nl2br(htmlspecialchars($metaOficial['ensayo_realizado'], ENT_QUOTES, 'UTF-8'));
    $metodoMuestreo = htmlspecialchars($metaOficial['metodo_muestreo'], ENT_QUOTES, 'UTF-8');
    $codigoOS = htmlspecialchars($detalle['codigo_os'] ?? 'OS-S/N', ENT_QUOTES, 'UTF-8');
    $tecnicoNom = htmlspecialchars(!empty($detalle['tecnico_muestreo']) ? $detalle['tecnico_muestreo'] : 'Personal Técnico Autorizado', ENT_QUOTES, 'UTF-8');
    $ensayadoPor = htmlspecialchars($metaOficial['ensayado_por'] ?? 'Laboratorio CYCSA', ENT_QUOTES, 'UTF-8');
    $obs = !empty($detalle['observaciones']) ? htmlspecialchars($detalle['observaciones'], ENT_QUOTES, 'UTF-8') : 'Ensayos ejecutados bajo condiciones ambientales y parámetros establecidos en la norma técnica correspondiente. Equipos con calibración trazable vigente.';

    $datosParaCodigo = !empty($resultados) ? $resultados : (!empty($muestrasSeteadas) ? $muestrasSeteadas : ($detalle['resultados_json'] ?? []));
    $decMatriz = json_decode($detalle['resultados_json'] ?? '', true) ?: [];
    $reemision = $decMatriz['reemision'] ?? [];
    $versionActual = (int)($decMatriz['version_actual'] ?? 1);
    $versionOpcionPdf = isset($opcionesPdf['version']) ? (int)$opcionesPdf['version'] : 0;
    $versionEfectivaPdf = $versionOpcionPdf > 0 ? $versionOpcionPdf : $versionActual;
    $sustituyeA = !empty($opcionesPdf['sustituye_a']) ? (string)$opcionesPdf['sustituye_a'] : ($reemision['sustituye_a'] ?? null);
    $motivoReemision = !empty($opcionesPdf['motivo_reemision']) ? (string)$opcionesPdf['motivo_reemision'] : ($reemision['motivo'] ?? null);

    $mapaVersionesMuestrasPdf = [];
    if (isset($opcionesPdf['mapa_versiones_muestras']) && is_array($opcionesPdf['mapa_versiones_muestras'])) {
        $mapaVersionesMuestrasPdf = $opcionesPdf['mapa_versiones_muestras'];
    } elseif (isset($decMatriz['muestras_versiones']) && is_array($decMatriz['muestras_versiones'])) {
        $mapaVersionesMuestrasPdf = $decMatriz['muestras_versiones'];
    }
    $maxVerFilasPdf = function_exists('calcularVersionMaximaEnFilas')
        ? calcularVersionMaximaEnFilas($resultados, $mapaVersionesMuestrasPdf, $versionEfectivaPdf)
        : $versionEfectivaPdf;
    if (!empty($opcionesPdf['codigo_informe'])) {
        $codigoInformeConsecutivoRaw = (string)$opcionesPdf['codigo_informe'];
        if ($maxVerFilasPdf > 1 && function_exists('aplicarSufijoVersionACodigoInforme')) {
            $codigoInformeConsecutivoRaw = aplicarSufijoVersionACodigoInforme($codigoInformeConsecutivoRaw, $maxVerFilasPdf);
        }
        $codigoInformeConsecutivo = htmlspecialchars($codigoInformeConsecutivoRaw, ENT_QUOTES, 'UTF-8');
    } else {
        $codigoInformeConsecutivoRaw = generarCodigoInformeEnsayo(
            $datosParaCodigo,
            $metaOficial['fecha_muestreo'] ?? ($metaOficial['fecha_ingreso'] ?? null),
            $metaOficial['tipo_muestra'] ?? ($detalle['descripcion_ensayo'] ?? ''),
            $detalle['codigo_os'] ?? null
        );
        $verHeaderPdf = max($maxVerFilasPdf, (!empty($sustituyeA) ? $versionEfectivaPdf : 1));
        if ($verHeaderPdf > 1 && function_exists('aplicarSufijoVersionACodigoInforme')) {
            $codigoInformeConsecutivoRaw = aplicarSufijoVersionACodigoInforme($codigoInformeConsecutivoRaw, $verHeaderPdf);
        }
        $codigoInformeConsecutivo = htmlspecialchars($codigoInformeConsecutivoRaw, ENT_QUOTES, 'UTF-8');
    }

    $bannerSustituyeHtml = '';
    if ($versionEfectivaPdf > 1 && !empty($sustituyeA)) {
        $bannerSustituyeHtml = '<div style="font-size: 8px; font-weight: bold; color: #b91c1c; background: #fee2e2; border: 1px solid #f87171; padding: 2px 6px; margin-top: 2px; border-radius: 3px; display: inline-block;">SUSTITUYE AL INFORME: ' . htmlspecialchars($sustituyeA, ENT_QUOTES, 'UTF-8') . ' (Motivo: ' . htmlspecialchars((string)$motivoReemision, ENT_QUOTES, 'UTF-8') . ')</div>';
    }

    if (empty($resultados) && !empty($muestrasSeteadas)) {
        foreach ($muestrasSeteadas as $ms) {
            $row = [];
            foreach ($columnas as $col) {
                if ($col === 'Código laboratorio' || $col === 'Codigo Lab') $row[$col] = $ms['codigo_lab'] ?? '';
                elseif ($col === 'Nombre muestra') $row[$col] = $ms['nombre_muestra'] ?? '';
                else $row[$col] = '';
            }
            $resultados[] = $row;
        }
    }

        $defaultColMethods = [
        'P.V.S Max (kg/m³)' => 'ASTM D698 / D1557',
        'P.V.S. Máx (kg/m³)' => 'ASTM D698 / D1557',
        'Humedad Óptima ((% )(P/P))' => 'ASTM D2216-19',
        'Humedad Óptima (% P/P)' => 'ASTM D2216-19',
        'P.V.S.Sitio (kg/m³)' => 'ASTM D6938 / D1556',
        'P.V.S. Sitio (kg/m³)' => 'ASTM D6938 / D1556',
        'P.V.S.Sitio (kg/cm²)' => 'ASTM D6938 / D1556',
        'Humedad Sitio ((%) (P/P))' => 'ASTM D6938 / D2216',
        'Humedad Sitio (% P/P)' => 'ASTM D6938 / D2216',
        'Compactación ((%) (P/P))' => 'ASTM D6938-23',
        'Compactación (% P/P)' => 'ASTM D6938-23',
        'Espesor (cm)' => '',
        'Profundidad (cm)' => '',
        'Área (in²)' => 'ASTM C39/C39M-26',
        'Área (cm²)' => 'ASTM C39/C39M-26',
        'Reven. (in)' => 'ASTM C143/C143M-26b',
        'Reven. (cm)' => 'ASTM C143/C143M-26b',
        'Temp. (°C)' => 'ASTM C1064/C1064M-23',
        'Carga (lb)' => 'ASTM C39/C39M-26',
        'Carga (kg)' => 'ASTM C39/C39M-26',
        'Peso Volumétrico (kg/m³)' => 'ASTM C39/C39M-26',
        'Diseño de concreto (lb/in²)' => '',
        'R. Compresión (lb/in²)' => 'ASTM C39/C39M-26',
        'R. Compresión (kg/cm²)' => 'ASTM C39/C39M-26',
        'R. Compresión (kgf/cm²)' => 'ASTM C39/C39M-26',
        'Módulo de Ruptura (kg/cm²)' => 'ASTM C78/C78M-22',
        'Módulo de Ruptura (lb/in²)' => 'ASTM C78/C78M-22',
        'Luz entre apoyos (cm)' => 'ASTM C78/C78M-22',
        'Ancho promedio (cm)' => 'ASTM C78/C78M-22',
        'Altura promedio (cm)' => 'ASTM C78/C78M-22'
    ];
    $schemaMethods = $schemaInfo['column_methods'] ?? [];
    $colMethods = array_merge($defaultColMethods, is_array($schemaMethods) ? $schemaMethods : []);

    $fontSizeTh = (count($columnas) >= 12) ? '6.6px' : '7.6px';
    $fontSizeMetodo = (count($columnas) >= 12) ? '5.6px' : '6.6px';

    // Detectar si el formato ya incluye "Método de ensayo" como columna propia (ej. Granulometrías PE-06 / PE-16)
    $tieneColumnaMetodoIntegradaPdf = false;
    foreach ($columnas as $colChkPdf) {
        if (stripos(normalizarTextoClavePHP((string)$colChkPdf), 'metododeensayo') !== false) {
            $tieneColumnaMetodoIntegradaPdf = true;
            break;
        }
    }

    // Fila 1: Encabezado superior con Métodos de Ensayo oficiales (ASTM), sin columna extra #
    $trMetodos = '';
    if (!$tieneColumnaMetodoIntegradaPdf) {
        $trMetodos = '<tr class="tr-metodos">';
        $hasSampleCols = count($columnas) >= 2 && (stripos($columnas[0], 'código') !== false || stripos($columnas[0], 'codigo') !== false || stripos($columnas[0], 'lab') !== false);
        $startColIdx = $hasSampleCols ? 2 : 1;
        $spanMetodo = $hasSampleCols ? 2 : 1;

        $trMetodos .= '<th colspan="' . $spanMetodo . '" style="border: 1px solid #000; background: transparent; padding: 3px 2px; text-align: center; vertical-align: middle; font-weight: bold; font-size: ' . $fontSizeTh . '; white-space: normal; word-wrap: break-word;">Método de ensayo</th>';

        for ($ci = $startColIdx; $ci < count($columnas); $ci++) {
            $cCol = $columnas[$ci];
            $cColLabel = (stripos($cCol, 'P.V.S') !== false || stripos($cCol, 'volum') !== false) ? str_replace(['kg/cm²', 'kg/cm2'], 'kg/m³', $cCol) : $cCol;
            $cMetodo = $colMethods[$cCol] ?? ($colMethods[$cColLabel] ?? '');
            $trMetodos .= '<th style="border: 1px solid #000; background: transparent; padding: 2.5px 2px; text-align: center; vertical-align: middle; font-weight: normal; font-size: ' . $fontSizeMetodo . '; white-space: normal; word-wrap: break-word; line-height: 1.1;">' . htmlspecialchars($cMetodo, ENT_QUOTES, 'UTF-8') . '</th>';
        }
        $trMetodos .= '</tr>';
    }

    // 2.18: Asteriscos por columna (* o **) o por valor
    $mapaAsteriscosPdf = resolverMapaAsteriscosColumnas($metaOficial);
    $tieneAsteriscoSimple = false;

    // Fila 2: Nombres oficiales de las Columnas de resultados
    $trColumnas = '<tr class="tr-columnas">';
    foreach ($columnas as $col) {
        $colLabelBase = (stripos($col, 'P.V.S') !== false || stripos($col, 'volum') !== false) ? str_replace(['kg/cm²', 'kg/cm2'], 'kg/m³', $col) : $col;
        $marcaInfoPdf = obtenerMarcaAsteriscoColumna($colLabelBase, $mapaAsteriscosPdf);
        if ($marcaInfoPdf['marca'] === '*') {
            $tieneAsteriscoSimple = true;
        }
        $colLabel = formatearEncabezadoConAsterisco($colLabelBase, $mapaAsteriscosPdf);
        if (str_starts_with(trim($colLabel), '*') && !str_starts_with(trim($colLabel), '**')) {
            $tieneAsteriscoSimple = true;
        }
        $trColumnas .= '<th style="border: 1px solid #000; background: transparent; padding: 3.5px 2.5px; text-align: center; vertical-align: middle; font-weight: bold; font-size: ' . $fontSizeTh . '; line-height: 1.15; white-space: normal; word-wrap: break-word;">' . htmlspecialchars($colLabel, ENT_QUOTES, 'UTF-8') . '</th>';
    }
    $trColumnas .= '</tr>';

    $theadHtml = $trMetodos . $trColumnas;
    $theadThs = $theadHtml;
    $fontSizeTd = (count($columnas) >= 12) ? '7.2px' : '8.0px';

    // Escaneo previo de asteriscos (*) en todas las filas antes de construir notas y paginación
    if (!empty($resultados)) {
        foreach ($resultados as $filaScan) {
            if (!is_array($filaScan)) continue;
            foreach ($columnas as $colScan) {
                $valScan = trim((string)buscarValorEnFilaPHP($filaScan, $colScan, $schemaInfo['column_aliases'][$colScan] ?? null));
                if ($valScan !== '' && str_starts_with($valScan, '*') && !str_starts_with($valScan, '**')) {
                    $tieneAsteriscoSimple = true;
                    break 2;
                }
            }
        }
    }

    $construirTbodyPdf = static function (array $filasPagina, int $offsetInicio) use ($columnas, $schemaInfo, $fontSizeTd, $versionEfectivaPdf, $mapaAsteriscosPdf, $mapaVersionesMuestrasPdf): string {
        $htmlTrs = '';
        if (!empty($filasPagina)) {
            foreach ($filasPagina as $fila) {
                $htmlTrs .= '<tr>';
                foreach ($columnas as $col) {
                    $val = is_array($fila) ? buscarValorEnFilaPHP($fila, $col, $schemaInfo['column_aliases'][$col] ?? null) : '';
                    $isCode = ($col === 'Código laboratorio' || $col === 'Codigo Lab');
                    if ($isCode && trim((string)$val) !== '') {
                        $verMuestraPdf = function_exists('resolverVersionMuestraParaCodigo')
                            ? resolverVersionMuestraParaCodigo((string)$val, $mapaVersionesMuestrasPdf, $versionEfectivaPdf)
                            : $versionEfectivaPdf;
                        if ($verMuestraPdf > 1) {
                            $val = formatearCodigoMuestraVersionado((string)$val, $verMuestraPdf);
                        }
                    }
                    $colLabelCell = (stripos($col, 'P.V.S') !== false || stripos($col, 'volum') !== false) ? str_replace(['kg/cm²', 'kg/cm2'], 'kg/m³', $col) : $col;
                    $val = formatearValorCeldaConAsterisco((string)$val, $colLabelCell, $mapaAsteriscosPdf);
                    $align = 'center';
                    $fontW = $isCode ? 'bold' : 'normal';
                    $htmlTrs .= '<td style="border: 1px solid #000; padding: 3px 2.5px; font-size: ' . $fontSizeTd . '; text-align: ' . $align . '; vertical-align: middle; font-weight: ' . $fontW . '; white-space: normal; word-wrap: break-word; line-height: 1.18;">' . htmlspecialchars((string)$val, ENT_QUOTES, 'UTF-8') . '</td>';
                }
                $htmlTrs .= '</tr>';
            }
        } else {
            for ($k = 1; $k <= 4; $k++) {
                $htmlTrs .= '<tr>';
                foreach ($columnas as $col) {
                    $htmlTrs .= '<td style="border: 1px solid #000; padding: 2.5px 3px; text-align: center; color: #777;">&mdash;</td>';
                }
                $htmlTrs .= '</tr>';
            }
        }
        return $htmlTrs;
    };

    // B.5 / 1.13: Si es formato RT-FM-22 B (compactación), incluir Nota 1 SOLO si hay equipo explícito
    if (strpos($codigoFormatoOficial, 'RT-FM-22 B') !== false || strpos($archivoMd, 'compactacion') !== false || strpos($archivoMd, 'densimetro') !== false) {
        $tieneNota1 = false;
        foreach ($notasOficiales as $idxNota => $notaExistente) {
            if (stripos($notaExistente, 'Nota 1') !== false || stripos($notaExistente, 'TROXLER') !== false || stripos($notaExistente, 'Muestra tomada con equipo') !== false) {
                if (!empty($metaOficial['nota_equipo_densimetro'])) {
                    $notasOficiales[$idxNota] = $metaOficial['nota_equipo_densimetro'];
                    $tieneNota1 = true;
                } else {
                    unset($notasOficiales[$idxNota]);
                }
                break;
            }
        }
        $notasOficiales = array_values($notasOficiales);
        if (!$tieneNota1 && !empty($metaOficial['nota_equipo_densimetro'])) {
            $notasOficiales[] = $metaOficial['nota_equipo_densimetro'];
        }
    }

    $esFormatoAcreditadoPdf = (!$sinLogoAcreditacion && !empty($metaOficial['logo_acreditacion']));
    $yaTieneNotaAsteriscoPdf = false;
    $yaTieneNotaGraficaPdf = false;
    foreach ($notasOficiales as $nExPdf) {
        if (stripos((string)$nExPdf, 'fuera del alcance de acreditación') !== false || stripos((string)$nExPdf, 'marcados con *') !== false) {
            $yaTieneNotaAsteriscoPdf = true;
        }
        if (stripos((string)$nExPdf, 'gráfica de comparación') !== false) {
            $yaTieneNotaGraficaPdf = true;
        }
    }

    // 2.18 / PT-13 Ver. 5 Rev. 2: Leyenda automática de asterisco (*)
    if (($esFormatoAcreditadoPdf || $tieneAsteriscoSimple) && !$yaTieneNotaAsteriscoPdf) {
        $notasOficiales[] = 'Nota: Los resultados de ensayo marcados con * se basan en actividades de ensayo fuera del alcance de acreditación';
    }
    // CYCSA-PT-13 Ver. 5 Rev. 2 Sec. 5.3 a: Nota obligatoria de No Declaración de Conformidad en Granulometría
    if (stripos($archivoMd . ' ' . ($metaOficial['ensayo_realizado'] ?? ''), 'granulometr') !== false && !$yaTieneNotaGraficaPdf) {
        $notasOficiales[] = 'Nota: La gráfica de comparación incluida no constituye una declaración de conformidad. El laboratorio no aplica regla de decisión ni emite declaraciones de conformidad en este informe.';
    }
    // CYCSA-PT-13 Ver. 5 Rev. 2 Sec. 5.2.1 c (Rev. 44): Identificación de laboratorio externo
    if (!empty($metaOficial['es_laboratorio_externo'])) {
        $nomLabExtPdf = trim((string)($metaOficial['laboratorio_externo_nombre'] ?? ''));
        $notasOficiales[] = $nomLabExtPdf !== ''
            ? "Resultado de ensayo realizado por laboratorio externo: {$nomLabExtPdf}."
            : 'Resultado de ensayo realizado por laboratorio externo.';
    }
    // CYCSA-PT-13 Ver. 5 Rev. 2 Sec. 5.1 d: Leyenda informativa de emisión electrónica PDF
    $notasOficiales[] = 'Este informe electrónico es emitido al cliente con carácter informativo, el informe oficial es impreso en hoja de papel tamaño carta, membretado, sellado y con firma manuscrita en caso de que el cliente así lo requiera. El cliente es responsable de garantizar la no alteración del mismo.';

    // 2.12: Nota de Aditivos configurable (pie | cabecera | ambos)
    $notaAditivos = trim((string)($metaOficial['nota_aditivos'] ?? ''));
    $ubicacionAditivos = class_exists(\Cycsa\Modulos\Operaciones\Servicios\ConfigCalculoLabServicio::class)
        ? \Cycsa\Modulos\Operaciones\Servicios\ConfigCalculoLabServicio::obtener('informe_ubicacion_aditivos', 'pie')
        : 'pie';
    $aditivosCabeceraHtml = '';
    if ($notaAditivos !== '') {
        $aditivosEsc = htmlspecialchars($notaAditivos, ENT_QUOTES, 'UTF-8');
        if ($ubicacionAditivos === 'cabecera' || $ubicacionAditivos === 'ambos') {
            $aditivosCabeceraHtml = '<tr><td class="lbl-col">Aditivos:</td><td class="val-col" colspan="3">' . $aditivosEsc . '</td></tr>';
        }
        if ($ubicacionAditivos === 'pie' || $ubicacionAditivos === 'ambos') {
            $notasOficiales[] = 'Nota de Aditivos: ' . $notaAditivos;
        }
    }

    $bgCss = !empty($bgBase64) ? 'background-image: url("data:image/jpeg;base64,' . $bgBase64 . '"); background-size: ' . $pageSizeMm . '; background-repeat: no-repeat;' : '';

    $esVerticalPdf = ($orientacion === 'vertical');
    $marginLeftPdf = $esVerticalPdf ? '7.2mm' : '9mm';
    $marginRightPdf = $esVerticalPdf ? '7.2mm' : '9.5mm';
    $colorBarraAzulPdf = $esVerticalPdf ? '#243f84' : '#263f81';
    $topBarraAzulPdf = $sinLogo ? '30.5mm' : ($esVerticalPdf ? '41.2mm' : '40.5mm');
    $alturaBarraAzulPdf = $esVerticalPdf ? '1.65mm' : '1.8mm';
    $topZonaCabeceraPdf = $sinLogo ? '6mm' : '12mm';

    $notasHtml = '';
    if (!empty($notasOficiales)) {
        $notasHtml .= '<div class="notas-normativas">';
        foreach ($notasOficiales as $nota) {
            $notaStrPdf = (string)$nota;
            if (stripos($notaStrPdf, 'fuera del alcance de acreditación') !== false && stripos($notaStrPdf, 'marcados con *') !== false) {
                $textoSinPrefijo = htmlspecialchars((string)preg_replace('/^\s*(?:Nota\s*:\s*|\*\s*)/iu', '', $notaStrPdf), ENT_QUOTES, 'UTF-8');
                $notasHtml .= '<div class="nota-linea">Nota: <strong>' . $textoSinPrefijo . '</strong></div>';
            } else {
                $notasHtml .= '<div class="nota-linea">' . htmlspecialchars($notaStrPdf, ENT_QUOTES, 'UTF-8') . '</div>';
            }
        }
        $notasHtml .= '</div>';
    }
    $disclaimerEsc = htmlspecialchars($disclaimerOficial, ENT_QUOTES, 'UTF-8');

    $logoAcredHtml = '';
    $leftZonaCabecera = $sinLogo ? $marginLeftPdf : '46mm';
    $rightZonaCabecera = $sinLogo ? $marginRightPdf : '46mm';
    if ($esFormatoAcreditadoPdf) {
        $urlAcred = $metaOficial['logo_acreditacion'];
        $cleanPath = preg_replace('#^/Cycsa/publico/#', '', $urlAcred);
        $cleanPath = preg_replace('#^/publico/#', '', $cleanPath);
        $cleanPath = ltrim($cleanPath, '/');
        $rutaAcredAbs = dirname(__DIR__, 2) . '/publico/' . $cleanPath;
        if (file_exists($rutaAcredAbs) && is_file($rutaAcredAbs)) {
            $extImg = strtolower(pathinfo($rutaAcredAbs, PATHINFO_EXTENSION));
            $mimeImg = ($extImg === 'svg') ? 'image/svg+xml' : (($extImg === 'png') ? 'image/png' : (($extImg === 'webp') ? 'image/webp' : 'image/jpeg'));
            $base64Acred = 'data:' . $mimeImg . ';base64,' . base64_encode((string)file_get_contents($rutaAcredAbs));
            // Posición oficial de los formatos acreditados PJLA #134013: esquina superior derecha arriba de la barra azul
            $logoAcredHtml = '<div style="position: absolute; top: 5.5mm; right: ' . $marginRightPdf . '; height: 32mm; width: 38mm; text-align: right;"><img src="' . $base64Acred . '" style="max-height: 31mm; max-width: 37mm;"></div>';
        } else {
            $esFormatoAcreditadoPdf = false;
        }
    }

    // Encabezado Oficial UNIFICADO (idéntico para formatos acreditados y no acreditados; el sello PJLA aparece en esquina superior derecha solo cuando es acreditado)
    $cabeceraHtml = <<<CAB_OFICIAL
    <table style="width: 100%; height: 24mm; border-collapse: collapse;">
        <tr>
            <td style="text-align: center; vertical-align: middle;">
                <div style="font-size: 13px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.4px; color: #000000; font-family: Arial, Helvetica, sans-serif;">{$tituloInforme}</div>
                <div style="font-family: Arial, Helvetica, sans-serif; font-size: 11px; font-weight: 600; color: #000000; letter-spacing: 0.3px; margin-top: 2px;">{$codigoInformeConsecutivo}</div>
                <div style="font-family: Arial, Helvetica, sans-serif; font-size: 8px; font-weight: normal; color: #000000; margin-top: 2px;">{$codigoFormatoOficial}</div>
                {$bannerSustituyeHtml}
            </td>
        </tr>
    </table>
CAB_OFICIAL;

    // Firmas dinámicas oficiales: Izquierda = Revisado por, Derecha = Aprobado por (capturado directo del usuario)
    $revisionData = isset($decMatriz['revision']) && is_array($decMatriz['revision']) ? $decMatriz['revision'] : [];
    $firmantesPdf = resolverFirmantesInforme($detalle, $decMatriz);
    $revisadoMostrarPdf = htmlspecialchars($firmantesPdf['revisado_nombre'], ENT_QUOTES, 'UTF-8');
    $revisadoCargoPdf = htmlspecialchars($firmantesPdf['revisado_cargo'], ENT_QUOTES, 'UTF-8');
    $aprobadoMostrarPdf = htmlspecialchars($firmantesPdf['aprobado_nombre'], ENT_QUOTES, 'UTF-8');
    $aprobadoCargoPdf = htmlspecialchars($firmantesPdf['aprobado_cargo'], ENT_QUOTES, 'UTF-8');

    $obsPendientesTexto = trim((string)($metaOficial['observaciones_pendientes'] ?? ($revisionData['observaciones_pendientes'] ?? ($detalle['observaciones_pendientes'] ?? ''))));
    $obsPendientesHtml = '';
    if ($obsPendientesTexto !== '') {
        $obsPendientesHtml = '<div style="border: 1px solid #000; padding: 3px 6px; margin-bottom: 3px; font-size: 7px; background: transparent;"><strong>OBSERVACIONES PENDIENTES:</strong> ' . nl2br(htmlspecialchars($obsPendientesTexto, ENT_QUOTES, 'UTF-8')) . '</div>';
    }

    // La barra inferior del membrete oficial inicia en 28.7mm (horizontal) / 27.94mm (vertical);
    // ubicamos las firmas limpiamente arriba (29.5mm / 29mm) sin línea negra superior, tal como en los formatos oficiales.
    $zonaFirmasBottom = $esVerticalPdf ? '29mm' : '29.5mm';
    $zonaCuerpoBottomAjustado = $esVerticalPdf ? '45mm' : '43mm';
    $topZonaCuerpoPdf = $sinLogo ? '35mm' : ($esVerticalPdf ? '45.5mm' : '45mm');
    $metaOffsetLeftCss = 'width: 100%; margin-left: 0;';
    $marginBottomContMetaPdf = '8px';

    $firmasHtml = <<<FIRMAS
<div class="zona-firmas-pie">
    <table class="firmas-tbl">
        <tr>
            <td style="width: 50%; text-align: left; vertical-align: top; padding: 0;">
                <div style="display: inline-block; width: 225px; text-align: center;">
                    <div style="height: 24px;"></div>
                    <div style="padding-top: 2px;">
                        <div style="font-weight: bold; font-size: 8.5px; color: #000000;">{$revisadoMostrarPdf}</div>
                        <div style="color: #000000; font-size: 7.5px;">{$revisadoCargoPdf}</div>
                    </div>
                </div>
            </td>
            <td style="width: 50%; text-align: right; vertical-align: top; padding: 0;">
                <div style="display: inline-block; width: 225px; text-align: center;">
                    <div style="height: 24px;"></div>
                    <div style="padding-top: 2px;">
                        <div style="font-weight: bold; font-size: 8.5px; color: #000000;">{$aprobadoMostrarPdf}</div>
                        <div style="color: #000000; font-size: 7.5px;">{$aprobadoCargoPdf}</div>
                    </div>
                </div>
            </td>
        </tr>
    </table>
</div>
FIRMAS;

    $pdfW = $esVerticalPdf ? '215.9mm' : '279.4mm';
    $pdfH = $esVerticalPdf ? '279.0mm' : '215.5mm';
    $paginasPdf = paginarFilasInformeOficial($resultados, $esVerticalPdf, count($notasOficiales));
    $totalPaginasPdf = count($paginasPdf);
    $totalFilasPdf = count($resultados);

    $metaCompletaPdfHtml = <<<META_PDF
    <table class="meta-informe-tbl">
        <tr>
            <td class="lbl-col" style="width: 17%;">** Nombre del cliente:</td>
            <td class="val-col" style="width: 33%;">{$clienteNom}</td>
            <td class="lbl-col" style="width: 17%;">** Proyecto:</td>
            <td class="val-col" style="width: 33%;">{$proyNom}</td>
        </tr>
        <tr>
            <td class="lbl-col">** Dirección:</td>
            <td class="val-col">{$clienteDir}</td>
            <td class="lbl-col">** Fecha muestreo:</td>
            <td class="val-col">{$fechaMuestreo}</td>
        </tr>
        <tr>
            <td class="lbl-col">Fecha  recepción ítems de ensayo:</td>
            <td class="val-col">{$fechaIngreso}</td>
            <td class="lbl-col">Fecha de ejecución:</td>
            <td class="val-col">{$fechaEjecucion}</td>
        </tr>
        <tr>
            <td class="lbl-col">Tipo de muestra:</td>
            <td class="val-col">{$tipoMuestraOficial}</td>
            <td class="lbl-col">Fecha de emisión del informe:</td>
            <td class="val-col">{$fechaEmision}</td>
        </tr>
        <tr>
            <td class="lbl-col">** Procedimiento de muestreo:</td>
            <td class="val-col">{$procedimientoMuestreo}</td>
            <td class="lbl-col">Muestra tomada por:</td>
            <td class="val-col">{$muestraTomadaPor}</td>
        </tr>
        <tr>
            <td class="lbl-col" rowspan="3" style="vertical-align: top;">Ensayo realizado:</td>
            <td class="val-col" rowspan="3" style="vertical-align: top; line-height: 1.25;">{$ensayoRealizado}</td>
            <td class="lbl-col">Ensayado por:</td>
            <td class="val-col">{$ensayadoPor}</td>
        </tr>
        <tr>
            <td class="lbl-col">** Ubicación:</td>
            <td class="val-col">{$ubicacion}</td>
        </tr>
        <tr>
            <td class="lbl-col">Método de muestreo:</td>
            <td class="val-col">{$metodoMuestreo}</td>
        </tr>
        {$aditivosCabeceraHtml}
    </table>
META_PDF;

    $paginasBodyHtml = '';
    foreach ($paginasPdf as $pagInfo) {
        $numPag = (int)$pagInfo['pagina'];
        $esPrimera = !empty($pagInfo['es_primera']);
        $esUltima = !empty($pagInfo['es_ultima']);
        $offsetIni = (int)$pagInfo['offset_inicio'];
        $filasPag = $pagInfo['filas'];
        $rangoIni = $offsetIni + 1;
        $rangoFin = $offsetIni + count($filasPag);
        $tbodyPaginaHtml = $construirTbodyPdf($filasPag, $offsetIni);
        $breakCss = $esUltima ? 'page-break-after: auto;' : 'page-break-after: always;';
        $bottomCuerpoPag = $esUltima ? $zonaCuerpoBottomAjustado : '31mm';

        $cabeceraMetaPag = $esPrimera
            ? $metaCompletaPdfHtml
            : '<table class="meta-informe-tbl" style="border-bottom: 1px solid #cbd5e1; margin-bottom: ' . $marginBottomContMetaPdf . ';"><tr>'
              . '<td class="lbl-col" style="width: 14%;">** Cliente:</td><td class="val-col" style="width: 36%;">' . $clienteNom . '</td>'
              . '<td class="lbl-col" style="width: 14%;">** Proyecto:</td><td class="val-col" style="width: 36%;">' . $proyNom . '</td>'
              . '</tr><tr>'
              . '<td class="lbl-col">Informe:</td><td class="val-col" style="font-weight:bold;">' . $codigoInformeConsecutivo . ' · Continuación (Muestras #' . $rangoIni . ' a #' . $rangoFin . ' de ' . $totalFilasPdf . ')</td>'
              . '<td class="lbl-col">Página:</td><td class="val-col">Página ' . $numPag . ' de ' . $totalPaginasPdf . '</td>'
              . '</tr></table>';

        $cierrePagHtml = $esUltima
            ? '<div class="bloque-normativo" style="margin-top: 4px; margin-bottom: 3px;">'
              . '<div class="disclaimer-normativo">' . $disclaimerEsc . '</div>'
              . $notasHtml
              . '</div>'
              . $obsPendientesHtml
              . '<div class="linea-cierre-doc">-------------------------------- Última Línea ---------------------------------</div>'
            : '<div class="linea-cierre-doc" style="margin-top: 6px; font-style: italic;">Continúa en la página ' . ($numPag + 1) . ' de ' . $totalPaginasPdf . '...</div>';

        $firmasPagHtml = $esUltima ? $firmasHtml : '';

        $paginasBodyHtml .= <<<PAG_PDF
<div class="pagina-pdf" style="{$breakCss}">
    {$logoAcredHtml}
    <div class="zona-cabecera">
        {$cabeceraHtml}
    </div>
    <div class="linea-azul-superior"></div>
    <div class="zona-cuerpo" style="bottom: {$bottomCuerpoPag};">
        {$cabeceraMetaPag}
        <table class="matriz-tbl">
            <thead>{$theadHtml}</thead>
            <tbody>{$tbodyPaginaHtml}</tbody>
        </table>
        {$cierrePagHtml}
    </div>
    {$firmasPagHtml}
</div>
PAG_PDF;
    }

    $html = <<<HTML
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<style>
    @page {
        size: {$pageSizeMm};
        margin: 0;
    }
    body {
        margin: 0;
        padding: 0;
        font-family: Arial, Helvetica, sans-serif;
        color: #000000;
    }
    .pagina-pdf {
        width: {$pdfW};
        height: {$pdfH};
        position: relative;
        overflow: hidden;
        {$bgCss}
    }
    table, thead, tbody, tr, th, td {
        background: transparent !important;
        background-color: transparent !important;
    }
    .zona-cabecera {
        position: absolute;
        top: {$topZonaCabeceraPdf};
        left: {$leftZonaCabecera};
        right: {$rightZonaCabecera};
        height: 24mm;
    }
    .linea-azul-superior {
        position: absolute;
        top: {$topBarraAzulPdf};
        left: {$marginLeftPdf};
        right: {$marginRightPdf};
        height: {$alturaBarraAzulPdf};
        background-color: {$colorBarraAzulPdf};
    }
    .zona-cuerpo {
        position: absolute;
        top: {$topZonaCuerpoPdf};
        left: {$marginLeftPdf};
        right: {$marginRightPdf};
        bottom: {$zonaCuerpoBottomAjustado};
    }
    .zona-firmas-pie {
        position: absolute;
        bottom: {$zonaFirmasBottom};
        left: {$marginLeftPdf};
        right: {$marginRightPdf};
    }
    table.meta-informe-tbl {
        {$metaOffsetLeftCss}
        border-collapse: collapse;
        font-size: 7.8px;
        margin-bottom: 8px;
    }
    table.meta-informe-tbl td {
        padding: 1.3px 3px;
        vertical-align: top;
        font-size: 7.8px;
        color: #000000;
        line-height: 1.2;
    }
    .lbl-col {
        font-weight: bold;
        color: #000000;
        white-space: nowrap;
    }
    .val-col {
        color: #000000;
    }
    table.matriz-tbl {
        width: 100%;
        table-layout: auto;
        border-collapse: collapse;
        font-size: {$fontSizeTd};
        border: 1px solid #000;
        margin-bottom: 3px;
    }
    table.matriz-tbl th,
    table.matriz-tbl td {
        text-align: center;
        vertical-align: middle;
        word-wrap: break-word;
    }
    .bloque-normativo {
        margin-top: 2px;
        margin-bottom: 2px;
        font-size: 6.8px;
        line-height: 1.2;
    }
    .disclaimer-normativo {
        font-style: normal;
        color: #000000;
        text-align: justify;
        margin-bottom: 2px;
    }
    .notas-normativas {
        color: #000000;
        font-weight: normal;
    }
    .nota-linea {
        margin-bottom: 1px;
    }
    table.obs-tbl {
        width: 100%;
        border-collapse: collapse;
        margin-top: 2px;
        margin-bottom: 3px;
    }
    table.obs-tbl td {
        border: 1px solid #000;
        padding: 3px 6px;
        vertical-align: top;
        font-size: 7px;
    }
    .linea-cierre-doc {
        text-align: center;
        font-size: 7.5px;
        color: #333333;
        margin: 2px 0 3px 0;
        letter-spacing: 0.5px;
    }
    table.firmas-tbl {
        width: 100%;
        border-collapse: collapse;
        margin-top: 2px;
    }
    table.firmas-tbl td {
        width: 50%;
        text-align: center;
        vertical-align: top;
        padding: 0;
    }
</style>
</head>
<body>
{$paginasBodyHtml}
</body>
</html>
HTML;

    $dompdf->loadHtml($html);
    $dompdf->setPaper($esVerticalPdf ? [0, 0, 612.0, 792.0] : [0, 0, 792.0, 612.0], $esVerticalPdf ? 'portrait' : 'landscape');
    $dompdf->render();

    agregarNumeracionPaginasDompdf($dompdf, 'Página {PAGE_NUM} de {PAGE_COUNT}', $esVerticalPdf ? 20 : 24, $esVerticalPdf ? 18 : 38, 7.5, [0.0, 0.0, 0.0], true);

    return $dompdf->output();
}

/**
 * Genera el documento completo PDF (Propuesta Comercial + Reportes de Laboratorio de cada ensayo).
 */
function generarCotizacionCompletaPDF(array $cotizacion, array $detalles): string {
    $options = new Options();
    $options->set('isHtml5ParserEnabled', true);
    $options->set('isRemoteEnabled', false);
    $options->set('tempDir', dirname(__DIR__, 2) . '/storage/cache');
    $options->set('fontCache', dirname(__DIR__, 2) . '/storage/cache');
    $dompdf = new Dompdf($options);

    $fecha = date('d/m/Y', strtotime($cotizacion['fecha_creacion']));
    $subtotal = number_format($cotizacion['subtotal'], 2, '.', ',');
    $impuesto = number_format($cotizacion['impuesto'], 2, '.', ',');
    $total = number_format($cotizacion['total'], 2, '.', ',');

    $qrPath = dirname(__DIR__, 2) . '/publico/img/qr_terminos.png';
    $qrBase64 = '';
    if (file_exists($qrPath)) {
        $qrBase64 = 'data:image/png;base64,' . base64_encode(file_get_contents($qrPath));
    }

    $descuentoMonto = (float)($cotizacion['descuento'] ?? 0);
    $descuentoHtml = '';
    $netoMonto = (float)$cotizacion['subtotal'] - $descuentoMonto;
    $neto = number_format($netoMonto, 2, '.', ',');
    if ($descuentoMonto > 0) {
        $descuentoVal = number_format($descuentoMonto, 2, '.', ',');
        $descuentoHtml = "
        <tr>
            <td style=\"padding: 6px 10px; border-bottom: 1px solid #e2e8f0; color: #dc2626;\">Monto Descontado:</td>
            <td style=\"padding: 6px 10px; border-bottom: 1px solid #e2e8f0; text-align: right; font-weight: bold; color: #dc2626;\">-C$ {$descuentoVal}</td>
        </tr>
        <tr>
            <td style=\"padding: 6px 10px; border-bottom: 1px solid #e2e8f0; color: #334155; font-weight: 600;\">Precio con Descuento:</td>
            <td style=\"padding: 6px 10px; border-bottom: 1px solid #e2e8f0; text-align: right; font-weight: bold; color: #0f172a;\">C$ {$neto}</td>
        </tr>";
    }

    $ivaLabel = "IVA (15%):";
    if ((int)($cotizacion['exonerado'] ?? 0)) {
        $exNo = !empty($cotizacion['exoneracion_no']) ? ' (' . htmlspecialchars($cotizacion['exoneracion_no'], ENT_QUOTES, 'UTF-8') . ')' : '';
        $ivaLabel = "IVA (Exonerado{$exNo}):";
    }

    $rowsHtml = '';
    foreach ($detalles as $det) {
        $descText = htmlDescripcionCotizacionMultilinea($det['descripcion_ensayo'] ?? '');
        $descAdicional = htmlDescripcionCotizacionMultilinea($det['descripcion_adicional'] ?? '');
        $codigoServicio = !empty($det['codigo_servicio']) ? htmlspecialchars($det['codigo_servicio'], ENT_QUOTES, 'UTF-8') : 'N/A';
        $cant = number_format($det['cantidad'], 2, '.', ',');
        $precio = number_format($det['precio_unitario'], 2, '.', ',');
        $sub = number_format($det['subtotal'], 2, '.', ',');

        $metaHtml = '';
        if (!empty($det['observaciones'])) {
            $metaHtml .= "<span style=\"color:#475569; font-size:9px;\">Tiempo Entrega: <strong>" . htmlspecialchars($det['observaciones'], ENT_QUOTES, 'UTF-8') . "</strong></span>";
        }
        
        $desc = "<strong style=\"word-wrap:break-word; overflow-wrap:break-word; white-space:normal;\">{$descText}</strong>";
        if ($descAdicional !== '') {
            $desc .= "<div style=\"margin-top:3px; font-weight:normal; color:#334155; font-size:9px; line-height:1.35; word-wrap:break-word; overflow-wrap:break-word; white-space:normal;\">{$descAdicional}</div>";
        }
        if ($metaHtml) {
            $desc .= "<div style=\"margin-top: 3px; padding-top: 2px; border-top: 1px dashed #e2e8f0; font-size: 9px;\">{$metaHtml}</div>";
        }

        $rowsHtml .= "
        <tr>
            <td style=\"border: 1px solid #cbd5e1; padding: 6px 10px; font-size: 10px; font-family: monospace; text-align: center; color: #334155; font-weight: bold;\">{$codigoServicio}</td>
            <td style=\"border: 1px solid #cbd5e1; padding: 6px 10px; font-size: 11px; vertical-align: top; word-wrap: break-word; overflow-wrap: break-word; white-space: normal;\">{$desc}</td>
            <td style=\"border: 1px solid #cbd5e1; padding: 6px 10px; font-size: 11px; text-align: right;\">{$cant}</td>
            <td style=\"border: 1px solid #cbd5e1; padding: 6px 10px; font-size: 11px; text-align: right;\">C$ {$precio}</td>
            <td style=\"border: 1px solid #cbd5e1; padding: 6px 10px; font-size: 11px; text-align: right; font-weight: bold;\">C$ {$sub}</td>
        </tr>";
    }

    $configNotas = json_decode($cotizacion['configuracion_notes'] ?? $cotizacion['configuracion_notas'] ?? '', true) ?: [];

    // Resolver autorizador del descuento para la Política de Descuentos (Inciso 6.7 e)
    $autorizadorDesc = !empty($configNotas['descuento_autorizado_por']) 
        ? trim((string)$configNotas['descuento_autorizado_por']) 
        : '';
    if (empty($autorizadorDesc)) {
        $montoDescVal = (float)($cotizacion['descuento'] ?? 0);
        $subtotalVal = (float)($cotizacion['subtotal'] ?? 0);
        $pctVal = ($subtotalVal > 0) ? ($montoDescVal / $subtotalVal) * 100 : 0;
        if ($pctVal > 10) {
            $autorizadorDesc = 'Gerencia General';
        } elseif ($pctVal > 5) {
            $autorizadorDesc = 'Gerencia Administrativa';
        } else {
            $autorizadorDesc = 'Política Comercial (Automático)';
        }
    }
    if ($autorizadorDesc === 'Otro' && !empty($configNotas['descuento_autorizado_otro'])) {
        $autorizadorDesc = trim((string)$configNotas['descuento_autorizado_otro']);
    }
    $autorizadorHtml = htmlspecialchars($autorizadorDesc, ENT_QUOTES, 'UTF-8');

    $notasDisponibles = [
        'digital_pdf' => '<strong>Entrega Digital:</strong> Los informes de ensayo se entregan únicamente en formato digital (.PDF). Serán enviados al correo del contacto designado por el cliente.',
        'no_movilizacion' => '<strong>Movilización:</strong> No incluye movilización por traslado de muestras.',
        'entrega_laboratorio' => '<strong>Lugar de Entrega:</strong> Cliente toma las muestras y las entrega en Laboratorio CYCSA ubicado Km 83.5 Carretera León Managua.',
        'politica_descuento' => "<strong>Política de Descuento (Inciso 6.7 e):</strong> El descuento aplicado en la presente cotización cuenta con la debida aprobación y ha sido formalmente autorizado por: <strong>{$autorizadorHtml}</strong>.",
        'concreto' => '<strong>Muestreo de Concreto (Cilindros):</strong> El cliente deberá entregar los cilindros de concreto debidamente identificados (Nombre, Ubicación, Resistencia, Revenimiento) y de dimensiones estándar CYCSA-PE-07 (4"x8" o 6"x12").',
        'trae_muestra' => '<strong>Entrega de Muestras:</strong> El cliente traerá las muestras a las instalaciones del Laboratorio CYCSA Km 83.5 Carretera León-Managua.',
        'laboratorio_lleno' => '<strong>Condición de Tiempos:</strong> Los tiempos de entrega aplican a partir del ingreso de las muestras. La disponibilidad deberá ser consultada al momento de la entrega debido a variaciones en la carga del laboratorio.',
        'minimo_muestreo' => '<strong>Programación de Muestreo:</strong> Se requiere un cargo mínimo de C$ 4,400.00 más movilización para programar muestreos. Programación con un mínimo de 2 días hábiles de anticipación.'
    ];

    if (!empty($configNotas['politica_descuento']) || ((float)($cotizacion['descuento'] ?? 0) > 0 && (!isset($configNotas['politica_descuento']) || (string)$configNotas['politica_descuento'] === '1'))) {
        $configNotas['politica_descuento'] = 1;
    }

    $htmlNotas = '';
    foreach ($configNotas as $clave => $seleccionada) {
        if ($seleccionada && isset($notasDisponibles[$clave])) {
            $htmlNotas .= "<li style=\"margin-bottom: 5px;\">{$notasDisponibles[$clave]}</li>";
        }
    }

    $notesSeccion = '';
    if (!empty($htmlNotas)) {
        $notesSeccion = "
        <div style=\"margin-top: 15px;\">
            <h4 style=\"margin: 0 0 5px 0; color: #103487; font-size: 11px; text-transform: uppercase; border-bottom: 1px solid #e2e8f0; padding-bottom: 3px;\">Notas y Leyendas de Servicio</h4>
            <ul style=\"margin: 0; padding-left: 15px; font-size: 9px; color: #475569; line-height: 1.3;\">
                {$htmlNotas}
            </ul>
        </div>";
    }

    $contactosRaw = $cotizacion['contactos'] ?? '';
    $contactosHtml = '';
    if (!empty($contactosRaw)) {
        $lineas = explode("\n", $contactosRaw);
        $lineasHtml = '';
        foreach ($lineas as $linea) {
            $linea = trim($linea);
            if ($linea !== '') {
                $lineasHtml .= htmlspecialchars($linea, ENT_QUOTES, 'UTF-8') . '<br>';
            }
        }
        $contactosHtml = "
        <div style=\"margin-top: 12px; margin-bottom: 12px;\">
            <h4 style=\"margin: 0 0 4px 0; color: #103487; font-size: 10px; text-transform: uppercase; border-bottom: 1px solid #cbd5e1; padding-bottom: 2px;\">Contactos de Seguimiento</h4>
            <div style=\"font-size: 9px; color: #475569; line-height: 1.35;\">
                {$lineasHtml}
            </div>
        </div>";
    }

    $clienteNombre = htmlspecialchars($cotizacion['cliente_nombre'] ?? '', ENT_QUOTES, 'UTF-8');
    $clienteRuc = htmlspecialchars($cotizacion['cliente_ruc'] ?? 'N/A', ENT_QUOTES, 'UTF-8');
    $atencionA = htmlspecialchars($cotizacion['atencion_a'] ?? 'N/A', ENT_QUOTES, 'UTF-8');
    $proyectoNombre = htmlspecialchars($cotizacion['nombre_proyecto'] ?? '', ENT_QUOTES, 'UTF-8');
    $proyectoDireccion = htmlspecialchars($cotizacion['direccion_proyecto'] ?? 'N/A', ENT_QUOTES, 'UTF-8');
    $prioridad = htmlspecialchars($cotizacion['prioridad'] ?? 'Normal', ENT_QUOTES, 'UTF-8');
    $codigo = htmlspecialchars($cotizacion['codigo'] ?? '', ENT_QUOTES, 'UTF-8');
    $version = htmlspecialchars($cotizacion['version'] ?? '1', ENT_QUOTES, 'UTF-8');
    $condicionPago = htmlspecialchars($cotizacion['condicion_pago'] ?? '', ENT_QUOTES, 'UTF-8');
    $tiempoEntrega = htmlspecialchars($cotizacion['tiempo_entrega'] ?? '', ENT_QUOTES, 'UTF-8');
    $vigenciaOferta = htmlspecialchars($cotizacion['vigencia_oferta'] ?? '', ENT_QUOTES, 'UTF-8');
    $creadorNombre = htmlspecialchars($cotizacion['creador_nombre'] ?? 'Asesor Comercial', ENT_QUOTES, 'UTF-8');

    $html = "
    <!DOCTYPE html>
    <html lang=\"es\">
    <head>
        <meta charset=\"UTF-8\">
        <style>
            @page {
                size: A4 portrait;
                margin: 1.5cm;
            }
            .page-landscape {
                page-break-before: always;
                width: 100%;
                clear: both;
            }
            body {
                font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
                color: #1e293b;
                line-height: 1.4;
                font-size: 11px;
                margin: 0;
                padding: 0;
            }
            .totals-table td {
                padding: 4px 8px;
                font-size: 11px;
            }
            table, thead, tbody, tr, th, td {
                background: transparent !important;
                background-color: transparent !important;
            }
        </style>
    </head>
    <body>
        <!-- Header -->
        <table style=\"width: 100%; border-bottom: 2px solid #103487; padding-bottom: 15px; margin-bottom: 20px; border-collapse: collapse;\">
            <tr>
                <td style=\"width: 50%; vertical-align: top;\">
                    <span style=\"font-size: 28px; font-weight: bold; color: #103487;\">CYCSA</span><br>
                    <span style=\"font-size: 9px; color: #64748b; text-transform: uppercase; letter-spacing: 0.5px; font-weight: bold;\">Consultoría y Construcción S.A.</span>
                </td>
                <td style=\"width: 50%; text-align: right; vertical-align: top;\">
                    <span style=\"font-size: 16px; font-weight: bold; color: #103487;\">PROPUESTA ECONÓMICA</span><br>
                    <span style=\"font-size: 12px; font-weight: bold; color: #e31837; margin: 3px 0; display: block;\">Oferta N°: {$codigo} (v{$version})</span>
                    <span style=\"font-size: 9px; color: #64748b;\">Fecha: {$fecha}</span>
                </td>
            </tr>
        </table>

        <!-- Client & Project Details -->
        <table style=\"width: 100%; border-collapse: collapse; margin-bottom: 25px;\">
            <tr>
                <td style=\"width: 48%; vertical-align: top; border: 1px solid #e2e8f0; padding: 12px; border-radius: 6px; background-color: #f8fafc;\">
                    <h4 style=\"margin: 0 0 8px 0; color: #103487; font-size: 11px; text-transform: uppercase; border-bottom: 1px solid #cbd5e1; padding-bottom: 3px;\">Datos del Cliente</h4>
                    <table style=\"width: 100%; font-size: 10px;\">
                        <tr><td style=\"color: #64748b; padding: 2px 0;\">Cliente:</td><td style=\"font-weight: bold;\">{$clienteNombre}</td></tr>
                        <tr><td style=\"color: #64748b; padding: 2px 0;\">RUC:</td><td>{$clienteRuc}</td></tr>
                        <tr><td style=\"color: #64748b; padding: 2px 0;\">Atención a:</td><td>{$atencionA}</td></tr>
                        <tr><td style=\"color: #64748b; padding: 2px 0;\">Elaborado por:</td><td style=\"font-weight: bold; color: #103487;\">{$creadorNombre}</td></tr>
                    </table>
                </td>
                <td style=\"width: 4%;\"></td>
                <td style=\"width: 48%; vertical-align: top; border: 1px solid #e2e8f0; padding: 12px; border-radius: 6px; background-color: #f8fafc;\">
                    <h4 style=\"margin: 0 0 8px 0; color: #103487; font-size: 11px; text-transform: uppercase; border-bottom: 1px solid #cbd5e1; padding-bottom: 3px;\">Detalles del Proyecto</h4>
                    <table style=\"width: 100%; font-size: 10px;\">
                        <tr><td style=\"color: #64748b; padding: 2px 0;\">Proyecto:</td><td style=\"font-weight: bold;\">{$proyectoNombre}</td></tr>
                        <tr><td style=\"color: #64748b; padding: 2px 0;\">Ubicación:</td><td>{$proyectoDireccion}</td></tr>
                        <tr><td style=\"color: #64748b; padding: 2px 0;\">Prioridad:</td><td><span style=\"font-weight: bold;\">{$prioridad}</span></td></tr>
                    </table>
                </td>
            </tr>
        </table>

        <!-- Table of Items -->
        <table style=\"width: 100%; border-collapse: collapse; margin-bottom: 25px;\">
            <thead>
                <tr style=\"background-color: transparent; color: #103487;\">
                    <th style=\"border: 1px solid #cbd5e1; padding: 8px 10px; text-align: center; font-size: 11px; text-transform: uppercase; width: 18%;\">Código</th>
                    <th style=\"border: 1px solid #cbd5e1; padding: 8px 10px; text-align: left; font-size: 11px; text-transform: uppercase;\">Descripción del Ensayo / Servicio</th>
                    <th style=\"border: 1px solid #cbd5e1; padding: 8px 10px; text-align: right; font-size: 11px; text-transform: uppercase; width: 50px;\">Cant.</th>
                    <th style=\"border: 1px solid #cbd5e1; padding: 8px 10px; text-align: right; font-size: 11px; text-transform: uppercase; width: 90px;\">Precio Unit.</th>
                    <th style=\"border: 1px solid #cbd5e1; padding: 8px 10px; text-align: right; font-size: 11px; text-transform: uppercase; width: 110px;\">Subtotal</th>
                </tr>
            </thead>
            <tbody>
                {$rowsHtml}
            </tbody>
        </table>

        <!-- Summary Totals -->
        <table class=\"totals-table\" style=\"width: 100%; border-collapse: collapse; margin-top: 15px;\">
            <tr>
                <td style=\"width: 60%; vertical-align: top; padding-right: 20px;\">
                    <table style=\"font-size: 9px; line-height: 1.4; color: #475569; margin-bottom: 8px;\">
                        <tr><td style=\"padding-right: 8px;\"><strong>Condición de Pago:</strong></td><td>{$condicionPago}</td></tr>
                        <tr><td style=\"padding-right: 8px;\"><strong>Tiempo de Entrega:</strong></td><td>{$tiempoEntrega}</td></tr>
                        <tr><td style=\"padding-right: 8px;\"><strong>Vigencia de Oferta:</strong></td><td>{$vigenciaOferta}</td></tr>
                    </table>
                    <div style=\"font-size: 8.2px; color: #475569; line-height: 1.25; border-top: 1px dashed #cbd5e1; padding-top: 6px; margin-bottom: 8px;\">
                        <strong>Pago a nombre de CYC.S.A y/o depositar en las siguientes cuentas:</strong><br>
                        BANPRO: C$ 10010207085164 | $ 10010210874512 &bull; BAC: C$ 357-02445-4 | $ 363259490<br>
                        LAFISE: C$ 550-2000-11 &bull; RUC: J0310000073465
                    </div>
                    <div>
                        <table style=\"border-collapse: collapse;\">
                            <tr>
                                <td style=\"vertical-align: middle; padding-right: 8px;\">
                                    <span style=\"font-size: 7.5px; font-weight: bold; color: #475569; text-transform: uppercase; display: block; margin-bottom: 1px;\">Ver términos y condiciones del servicio</span>
                                    <span style=\"font-size: 7px; color: #64748b;\">Escanea para ver las políticas y términos oficiales de CYCSA.</span>
                                </td>
                                <td style=\"vertical-align: middle;\">
                                    <img src=\"{$qrBase64}\" style=\"height: 60px; width: 60px; border: 1px solid #cbd5e1; padding: 1px; background: white; border-radius: 4px;\">
                                </td>
                            </tr>
                        </table>
                    </div>
                </td>
                <td style=\"width: 40%; vertical-align: top;\">
                    <table style=\"width: 100%; border-collapse: collapse; background-color: #f8fafc; border: 1px solid #cbd5e1; border-radius: 4px;\">
                        <tr>
                            <td style=\"padding: 6px 10px; border-bottom: 1px solid #e2e8f0;\">Precio Base (Subtotal):</td>
                            <td style=\"padding: 6px 10px; border-bottom: 1px solid #e2e8f0; text-align: right; font-weight: bold;\">C$ {$subtotal}</td>
                        </tr>
                        {$descuentoHtml}
                        <tr>
                            <td style=\"padding: 6px 10px; border-bottom: 1px solid #e2e8f0;\">{$ivaLabel}</td>
                            <td style=\"padding: 6px 10px; border-bottom: 1px solid #e2e8f0; text-align: right; font-weight: bold;\">C$ {$impuesto}</td>
                        </tr>
                        <tr style=\"background-color: #f1f5f9;\">
                            <td style=\"padding: 8px 10px; font-weight: bold; color: #103487; font-size: 12px;\">TOTAL:</td>
                            <td style=\"padding: 8px 10px; font-weight: bold; color: #103487; font-size: 12px; text-align: right;\">C$ {$total}</td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>

        {$notesSeccion}

        <!-- Project Contacts -->
        {$contactosHtml}

        <!-- Signature Section -->
        <table style=\"width: 100%; margin-top: 35px; border-collapse: collapse;\">
            <tr>
                <td style=\"width: 45%; text-align: center; vertical-align: bottom;\">
                    <div style=\"border-top: 1px solid #cbd5e1; width: 85%; margin: 0 auto; padding-top: 4px; font-size: 9px; color: #475569;\">
                        <strong>Preparado por:</strong><br>
                        {$creadorNombre}<br>
                        CYCSA Laboratorio
                    </div>
                </td>
                <td style=\"width: 10%;\"></td>
                <td style=\"width: 45%; text-align: center; vertical-align: bottom;\">
                    <div style=\"border-top: 1px solid #cbd5e1; width: 85%; margin: 0 auto; padding-top: 4px; font-size: 9px; color: #475569;\">
                        <strong>Aceptado por el Cliente:</strong><br>
                        Firma / Sello Autorizado<br>
                        Fecha: ____/____/______
                    </div>
                </td>
            </tr>
        </table>
    </body>
    </html>";

    $rutaSchema = __DIR__ . '/../../database/ensayos/formatos_schema.json';
    if (!file_exists($rutaSchema)) {
        $rutaSchema = __DIR__ . '/../datos_ensayos_markdown/formatos_schema.json';
    }
    $schemaData = file_exists($rutaSchema) ? json_decode(file_get_contents($rutaSchema), true) : [];

    // Append report sheets
    foreach ($detalles as $det) {
        if (!empty($det['formato_reporte']) && !empty($det['archivo_markdown'])) {
            $archivoMd = $det['archivo_markdown'];
            $columns = $schemaData[$archivoMd]['columns'] ?? ["Código laboratorio", "Nombre muestra", "Resultado"];
            $filas = json_decode($det['resultados_json'] ?? '', true) ?: [];
            if (isset($filas['filas'])) {
                $filas = $filas['filas'];
            }
            $resultados = is_array($filas) ? $filas : [];
            $resultados = filtrarFilasPublicasMatriz($resultados);
            $filas = $resultados;

            // Render table columns
            $theadHtml = '';
            foreach ($columns as $col) {
                $theadHtml .= "<th style=\"border: 1px solid #cbd5e1; padding: 4px 5px; text-align: left; font-size: 7.5px; color: #475569; text-transform: uppercase; font-weight: bold;\">" . htmlspecialchars($col, ENT_QUOTES, 'UTF-8') . "</th>";
            }

            // Render table rows
            $tbodyHtml = '';
            if (empty($filas)) {
                for ($r = 0; $r < 5; $r++) {
                    $tbodyHtml .= "<tr>";
                    foreach ($columns as $col) {
                        $tbodyHtml .= "<td style=\"border: 1px solid #cbd5e1; padding: 6px 5px; height: 14px;\">&nbsp;</td>";
                    }
                    $tbodyHtml .= "</tr>";
                }
            } else {
                foreach ($filas as $fila) {
                    $tbodyHtml .= "<tr>";
                    foreach ($columns as $col) {
                        $val = $fila[$col] ?? '';
                        $tbodyHtml .= "<td style=\"border: 1px solid #cbd5e1; padding: 4px 5px; font-size: 7.5px;\">" . htmlspecialchars($val, ENT_QUOTES, 'UTF-8') . "</td>";
                    }
                    $tbodyHtml .= "</tr>";
                }
            }

            $tipoMuestra = htmlspecialchars($det['tipo_muestra'] ?? 'Suelo', ENT_QUOTES, 'UTF-8');
            $procedimientoMuestreo = htmlspecialchars($det['procedimiento_muestreo'] ?? 'Aleatorio', ENT_QUOTES, 'UTF-8');
            $ensayoRealizado = htmlspecialchars($det['descripcion_ensayo'] ?? '', ENT_QUOTES, 'UTF-8');
            $codigoFormato = htmlspecialchars($det['codigo_formato'] ?? $det['formato_reporte'], ENT_QUOTES, 'UTF-8');
            $normaAstm = htmlspecialchars($det['norma_astm'] ?? 'N/A', ENT_QUOTES, 'UTF-8');
            $nombreFormato = htmlspecialchars($det['formato_nombre'] ?? 'Informe de Ensayo', ENT_QUOTES, 'UTF-8');

            $formatoDisc = !empty($schemaData[$archivoMd]['disclaimer']) ? htmlspecialchars($schemaData[$archivoMd]['disclaimer'], ENT_QUOTES, 'UTF-8') : 'Consultoría y Construcción SA. CYCSA es responsable únicamente de la exactitud de los resultados realizados en las muestras recibidas y tomadas en campo. No se debe de reproducir este informe de ensayo sin la aprobación formal de Consultoría y Construcción SA. CYCSA.';
            $formatoNotas = !empty($schemaData[$archivoMd]['notas']) && is_array($schemaData[$archivoMd]['notas']) ? $schemaData[$archivoMd]['notas'] : [];
            $formatoNotasHtml = '';
            if (!empty($formatoNotas)) {
                $formatoNotasHtml = '<div style="margin-top: 4px; font-size: 8px; color: #334155; line-height: 1.3;">';
                foreach ($formatoNotas as $fn) {
                    $formatoNotasHtml .= '<div style="margin-bottom: 2px;">' . htmlspecialchars($fn, ENT_QUOTES, 'UTF-8') . '</div>';
                }
                $formatoNotasHtml .= '</div>';
            }

            $html .= "
            <div class=\"page-landscape\">
                <table style=\"width: 100%; border-bottom: 2px solid #103487; padding-bottom: 8px; margin-bottom: 12px; border-collapse: collapse;\">
                    <tr>
                        <td style=\"width: 60%; vertical-align: top;\">
                            <span style=\"font-size: 20px; font-weight: bold; color: #103487;\">CYCSA</span><br>
                            <span style=\"font-size: 9px; color: #64748b; text-transform: uppercase; letter-spacing: 0.5px; font-weight: bold;\">Laboratorio de Ensayos y Control de Calidad</span><br>
                            <span style=\"font-size: 8px; color: #64748b; line-height: 1.2;\">Km 83.5 Carretera León-Managua, León, Nicaragua</span>
                        </td>
                        <td style=\"width: 40%; text-align: right; vertical-align: top;\">
                            <span style=\"font-size: 12px; font-weight: bold; color: #103487;\">" . strtoupper($nombreFormato) . "</span><br>
                            <span style=\"font-size: 11px; font-weight: bold; color: #1e293b; margin: 2px 0; display: block;\">{$codigoFormato}</span>
                        </td>
                    </tr>
                </table>

                <table style=\"width: 100%; margin-bottom: 15px; border-collapse: collapse; font-size: 9px;\">
                    <tr>
                        <td style=\"width: 18%; padding: 3px 0; color: #64748b;\">Nombre del cliente:</td>
                        <td style=\"width: 32%; padding: 3px 0; font-weight: bold;\">{$clienteNombre}</td>
                        <td style=\"width: 18%; padding: 3px 0; color: #64748b;\">Proyecto:</td>
                        <td style=\"width: 32%; padding: 3px 0; font-weight: bold;\">{$proyectoNombre}</td>
                    </tr>
                    <tr>
                        <td style=\"padding: 3px 0; color: #64748b;\">Dirección:</td>
                        <td style=\"padding: 3px 0;\">{$proyectoDireccion}</td>
                        <td style=\"padding: 3px 0; color: #64748b;\">Fecha muestreo:</td>
                        <td style=\"padding: 3px 0;\">{$fecha}</td>
                    </tr>
                    <tr>
                        <td style=\"padding: 3px 0; color: #64748b;\">Fecha de ingreso:</td>
                        <td style=\"padding: 3px 0;\">{$fecha}</td>
                        <td style=\"padding: 3px 0; color: #64748b;\">Fecha de ejecución:</td>
                        <td style=\"padding: 3px 0;\">{$fecha}</td>
                    </tr>
                    <tr>
                        <td style=\"padding: 3px 0; color: #64748b;\">Tipo de muestra:</td>
                        <td style=\"padding: 3px 0;\">{$tipoMuestra}</td>
                        <td style=\"padding: 3px 0; color: #64748b;\">Fecha de emisión:</td>
                        <td style=\"padding: 3px 0;\">" . date('d/m/Y') . "</td>
                    </tr>
                    <tr>
                        <td style=\"padding: 3px 0; color: #64748b;\">Procedimiento muestreo:</td>
                        <td style=\"padding: 3px 0;\">{$procedimientoMuestreo}</td>
                        <td style=\"padding: 3px 0; color: #64748b;\">Muestra tomada por:</td>
                        <td style=\"padding: 3px 0;\">Laboratorio - Consultoría y Construcción S.A. CYCSA</td>
                    </tr>
                    <tr>
                        <td style=\"padding: 3px 0; color: #64748b;\">Ensayo realizado:</td>
                        <td style=\"padding: 3px 0; font-weight: bold;\" colspan=\"3\">{$ensayoRealizado} (Norma: {$normaAstm})</td>
                    </tr>
                </table>

                <table style=\"width: 100%; border-collapse: collapse; margin-bottom: 20px;\">
                    <thead>
                        <tr style=\"background-color: #f1f5f9;\">
                            {$theadHtml}
                        </tr>
                    </thead>
                    <tbody>
                        {$tbodyHtml}
                    </tbody>
                </table>

                <div style=\"font-size: 8px; color: #475569; line-height: 1.3; margin-top: 12px; border-top: 1px solid #cbd5e1; padding-top: 6px;\">
                    <div style=\"font-style: italic;\">{$formatoDisc}</div>
                    {$formatoNotasHtml}
                </div>

                <table style=\"width: 100%; margin-top: 24px; margin-bottom: 12mm; border-collapse: collapse;\">
                    <tr>
                        <td style=\"width: 50%; text-align: center; vertical-align: bottom;\">
                            <div style=\"height: 28px;\"></div>
                            <div style=\"border-top: 1px solid #334155; width: 65%; margin: 0 auto; padding-top: 4px; font-size: 9px;\">
                                <strong>" . htmlspecialchars((string)(resolverFirmantesInforme($det)['revisado_nombre']), ENT_QUOTES, 'UTF-8') . "</strong><br>
                                " . htmlspecialchars((string)(resolverFirmantesInforme($det)['revisado_cargo']), ENT_QUOTES, 'UTF-8') . "
                            </div>
                        </td>
                        <td style=\"width: 50%; text-align: center; vertical-align: bottom;\">
                            <div style=\"height: 28px;\"></div>
                            <div style=\"border-top: 1px solid #334155; width: 65%; margin: 0 auto; padding-top: 4px; font-size: 9px;\">
                                <strong>" . htmlspecialchars((string)(resolverFirmantesInforme($det)['aprobado_nombre']), ENT_QUOTES, 'UTF-8') . "</strong><br>
                                " . htmlspecialchars((string)(resolverFirmantesInforme($det)['aprobado_cargo']), ENT_QUOTES, 'UTF-8') . "
                            </div>
                        </td>
                    </tr>
                </table>
            </div>";
        }
    }

    // Procesar Documento Adjunto (DOCX, Imagen, PDF, TXT, etc.)
    $infoAdjunto = procesarArchivoAdjuntoCotizacion($cotizacion, '');
    $anexoAdjuntoSeccion = $infoAdjunto['html'];
    $rutaPdfAdjuntoFusionar = $infoAdjunto['ruta_pdf'];

    $html .= $anexoAdjuntoSeccion . "</body></html>";

    $dompdf->loadHtml($html);
    $dompdf->render();

    $tienePdfAdjuntoParaFusionar = !empty($rutaPdfAdjuntoFusionar) && file_exists($rutaPdfAdjuntoFusionar);
    if (!$tienePdfAdjuntoParaFusionar) {
        agregarNumeracionPaginasDompdf($dompdf, 'Página {PAGE_NUM} de {PAGE_COUNT}', 26, 40, 9.0, [0.06, 0.20, 0.53], true);
    }

    $pdfSalida = $dompdf->output();

    if ($tienePdfAdjuntoParaFusionar) {
        $pdfFusionado = fusionarPdfConAdjunto($pdfSalida, $rutaPdfAdjuntoFusionar);
        if ($pdfFusionado !== $pdfSalida) {
            $pdfSalida = $pdfFusionado;
        } else {
            agregarNumeracionPaginasDompdf($dompdf, 'Página {PAGE_NUM} de {PAGE_COUNT}', 20, 34, 8.0, [0.12, 0.22, 0.39], true);
            $pdfSalida = $dompdf->output();
        }
    }

    return $pdfSalida;
}

/**
 * Genera el archivo PDF de la Hoja de Solicitud de Servicio CYCSA-RT-FM-13 usando Dompdf.
 */
function generarHojaSolicitudPDF(array $hoja, array $os): string {
    $options = new \Dompdf\Options();
    $options->set('isHtml5ParserEnabled', true);
    $options->set('isRemoteEnabled', false);
    $options->set('defaultFont', 'Arial');
    $options->set('tempDir', dirname(__DIR__, 2) . '/storage/cache');
    $options->set('fontCache', dirname(__DIR__, 2) . '/storage/cache');
    $dompdf = new \Dompdf\Dompdf($options);

    $logoPath = dirname(__DIR__, 2) . '/publico/img/logo_cycsa_rt_fm_13.png';
    if (!file_exists($logoPath)) {
        $logoPath = dirname(__DIR__, 2) . '/publico/img/logo_cycsa.jpg';
    }
    $logoBase64 = '';
    if (file_exists($logoPath)) {
        $logoBase64 = 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath));
    }

    $cb = function(bool $checked, string $label, string $extraUnderline = '', bool $alwaysUnderline = false): string {
        $box = $checked
            ? '<span style="display:inline-block; width:9px; height:9px; border:1px solid #4169e1; text-align:center; vertical-align:middle; line-height:8px; font-size:8px; font-family:\'DejaVu Sans\', sans-serif; margin-right:2px; color:#000000; font-weight:bold;">&#10003;</span>'
            : '<span style="display:inline-block; width:9px; height:9px; border:1px solid #4169e1; vertical-align:middle; margin-right:2px;"></span>';
        
        $underlineHtml = '';
        if (!empty($extraUnderline) || $alwaysUnderline) {
            $underlineHtml = ' <span style="display:inline-block; border-bottom:1px solid #4169e1; min-width:140px; color:#000; font-size:7.5pt; padding:0 2px;">' . htmlspecialchars($extraUnderline, ENT_QUOTES, 'UTF-8') . '&nbsp;</span>';
        }
        
        return '<span style="display:inline-block; margin-right:10px; font-size:7.5pt; color:#4169e1; vertical-align:middle;">' . $box . '<span style="vertical-align:middle;">' . $label . '</span>' . $underlineHtml . '</span>';
    };

    $naturalezaChecked = array_map('trim', explode(',', $hoja['naturaleza_muestra'] ?? ''));

    $llegadaRaw = $hoja['fecha_hora_llegada_laboratorio'] ?? '';
    $tsLlegada = strtotime($llegadaRaw);
    $fechaLlegadaStr = $tsLlegada ? date('Y-m-d', $tsLlegada) : $llegadaRaw;
    $horaLlegadaStr = $tsLlegada ? date('h:i a', $tsLlegada) : '';

    $muestras = json_decode($hoja['muestras_json'] ?? '[]', true) ?: [];
    $tablaMuestrasHtml = '';
    foreach ($muestras as $m) {
        if (!is_array($m)) {
            continue;
        }
        $codMuestraPdf = trim((string)($m['nombre_muestra'] ?? ($m['codigo_muestra'] ?? '')));
        // Las réplicas internas de Control de Calidad (-CR) son confidenciales y no se muestran en el PDF al cliente
        if (!empty($m['es_replica']) || str_ends_with(strtoupper($codMuestraPdf), '-CR')) {
            continue;
        }
        $tablaMuestrasHtml .= '<tr>
            <td style="border:1px solid #4169e1; padding:2px 5px; font-size:7.5pt; color:#000;">' . htmlspecialchars($codMuestraPdf, ENT_QUOTES, 'UTF-8') . '</td>
            <td style="border:1px solid #4169e1; padding:2px 5px; font-size:7.5pt; color:#000;">' . htmlspecialchars($m['descripcion'] ?? '', ENT_QUOTES, 'UTF-8') . '</td>
            <td style="border:1px solid #4169e1; padding:2px 5px; font-size:7.5pt; color:#000;">' . htmlspecialchars($m['info_importante'] ?? '', ENT_QUOTES, 'UTF-8') . '</td>
        </tr>';
    }
    if (empty($tablaMuestrasHtml)) {
        $tablaMuestrasHtml = '<tr>
            <td style="border:1px solid #4169e1; padding:3px; font-size:7.5pt; text-align:center; color:#64748b;">—</td>
            <td style="border:1px solid #4169e1; padding:3px; font-size:7.5pt; text-align:center; color:#64748b;">—</td>
            <td style="border:1px solid #4169e1; padding:3px; font-size:7.5pt; text-align:center; color:#64748b;">—</td>
        </tr>';
    }

    $numRegistro = !empty($hoja['numero_registro']) ? $hoja['numero_registro'] : str_pad((string)($hoja['id'] ?? $hoja['id_os'] ?? 1), 2, '0', STR_PAD_LEFT);

    $html = '
    <!DOCTYPE html>
    <html lang="es">
    <head>
        <meta charset="UTF-8">
        <style>
            @page {
                margin: 15pt 25pt 15pt 25pt;
                size: letter portrait;
            }
            body {
                font-family: Arial, Helvetica, sans-serif;
                color: #000000;
                margin: 0;
                padding: 0;
                font-size: 8pt;
                line-height: 1.2;
            }
            table {
                border-collapse: collapse;
                width: 100%;
                background: transparent !important;
            }
            table, thead, tbody, tr, th, td {
                background: transparent !important;
                background-color: transparent !important;
            }
            .outer-frame {
                border: 1.5px solid #4169e1;
                width: 100%;
            }
            .b-bottom {
                border-bottom: 1.5px solid #4169e1;
            }
            .b-bottom-thin {
                border-bottom: 1px solid #4169e1;
            }
            .b-right {
                border-right: 1px solid #4169e1;
            }
            .color-blue {
                color: #4169e1;
            }
            .bold {
                font-weight: bold;
            }
            .underline-cell {
                border-bottom: 1px solid #4169e1;
                color: #000000;
                padding-left: 3px;
            }
            .section-header {
                font-weight: bold;
                color: #4169e1;
                font-size: 8.5pt;
                padding: 2px 4px;
            }
            .sub-header {
                font-weight: bold;
                color: #4169e1;
                font-size: 7.8pt;
                padding: 1px 4px 1px 18pt;
            }
        </style>
    </head>
    <body>
        <div class="outer-frame">
            <!-- HEADER -->
            <table class="b-bottom">
                <tr>
                    <td style="width: 25%; padding: 3px 5px; vertical-align: middle;" class="b-right">
                        <table>
                            <tr>
                                <td style="width: 42px; vertical-align: middle;">
                                    ' . (!empty($logoBase64) ? '<img src="' . $logoBase64 . '" style="width: 38px; height: auto;">' : '<span style="font-size:16px; font-weight:bold; color:#4169e1;">CYCSA</span>') . '
                                </td>
                                <td style="vertical-align: middle; padding-left: 3px; font-size: 6.8pt; color: #4169e1; line-height: 1.15;">
                                    <strong>Consultoría y<br>Construcción S.A</strong><br>
                                    Km 83 carretera León-Managua<br>
                                    88516377, 88534238
                                </td>
                            </tr>
                        </table>
                    </td>
                    <td style="width: 45%; text-align: center; vertical-align: middle;" class="b-right">
                        <div style="font-family: \'Times New Roman\', Times, serif; font-size: 15pt; font-weight: bold; color: #4169e1; line-height: 1.1;">
                            HOJA DE SOLICITUD<br>DE SERVICIO
                        </div>
                    </td>
                    <td style="width: 30%; vertical-align: top; padding: 0;">
                        <table>
                            <tr>
                                <td style="padding: 1px 3px; font-size: 7pt; color: #4169e1; text-align: right;">
                                    A rellenar por el laboratorio
                                </td>
                            </tr>
                            <tr>
                                <td style="padding: 1px 3px; font-size: 8pt;">
                                    <table style="width: 100%;">
                                        <tr>
                                            <td style="color: #4169e1; font-size: 8pt;">Registro:</td>
                                            <td style="text-align: right; font-weight: bold; color: #000; font-size: 8.5pt;">' . htmlspecialchars($numRegistro, ENT_QUOTES, 'UTF-8') . '</td>
                                        </tr>
                                    </table>
                                </td>
                            </tr>
                            <tr>
                                <td style="padding: 1px 3px; font-size: 7pt; color: #4169e1; text-align: center;" class="b-bottom-thin">
                                    Fecha/Hora de llegada al Laboratorio
                                </td>
                            </tr>
                            <tr>
                                <td style="padding: 0;">
                                    <table>
                                        <tr>
                                            <td style="width: 50%; text-align: center; font-size: 7.5pt; padding: 2px 0; color: #000;" class="b-right">
                                                ' . htmlspecialchars($fechaLlegadaStr, ENT_QUOTES, 'UTF-8') . '
                                            </td>
                                            <td style="width: 50%; text-align: center; font-size: 7.5pt; padding: 2px 0; color: #000;">
                                                ' . htmlspecialchars($horaLlegadaStr, ENT_QUOTES, 'UTF-8') . '
                                            </td>
                                        </tr>
                                    </table>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>

            <!-- SECCIÓN 1: EMPRESA O CLIENTE -->
            <table class="b-bottom">
                <tr>
                    <td style="padding: 2px 5px;">
                        <table>
                            <tr>
                                <td class="bold color-blue" style="font-size: 8pt;">1. EMPRESA O CLIENTE QUE SOLICITA EL SERVICIO</td>
                                <td class="bold color-blue" style="font-size: 8pt; text-align: right;">Código de documento: ' . htmlspecialchars($hoja['codigo_documento'] ?? 'CYCSA-RT-FM-13', ENT_QUOTES, 'UTF-8') . '</td>
                            </tr>
                        </table>
                    </td>
                </tr>
                <tr>
                    <td style="padding: 0 5px 3px 5px;">
                        <table style="font-size: 7.8pt;">
                            <tr>
                                <td style="width: 50px; color: #4169e1;">Nombre:</td>
                                <td class="underline-cell">' . htmlspecialchars($hoja['nombre_empresa_o_cliente'] ?? '', ENT_QUOTES, 'UTF-8') . '</td>
                            </tr>
                            <tr>
                                <td style="color: #4169e1; padding-top: 2px;">Dirección:</td>
                                <td class="underline-cell" style="padding-top: 2px;">' . htmlspecialchars($hoja['direccion_proyecto'] ?? '', ENT_QUOTES, 'UTF-8') . '</td>
                            </tr>
                            <tr>
                                <td colspan="2" style="padding-top: 2px;">
                                    <table style="font-size: 7.8pt;">
                                        <tr>
                                            <td style="width: 50px; color: #4169e1;">Teléfono:</td>
                                            <td class="underline-cell" style="width: 150px;">' . htmlspecialchars($hoja['telefono'] ?? '', ENT_QUOTES, 'UTF-8') . '</td>
                                            <td style="width: 105px; color: #4169e1; padding-left: 10px;">Correo electrónico:</td>
                                            <td class="underline-cell">' . htmlspecialchars($hoja['correo_electronico'] ?? '', ENT_QUOTES, 'UTF-8') . '</td>
                                        </tr>
                                    </table>
                                </td>
                            </tr>
                            <tr>
                                <td colspan="2" style="padding-top: 2px;">
                                    <table style="font-size: 7.8pt;">
                                        <tr>
                                            <td style="width: 215px; color: #4169e1;">Nombre de la persona quien trae la muestra:</td>
                                            <td class="underline-cell">' . htmlspecialchars($hoja['nombre_persona_entrega_muestra'] ?? '', ENT_QUOTES, 'UTF-8') . '</td>
                                        </tr>
                                    </table>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>

            <!-- SECCIÓN 1: DATOS DE LA MUESTRA -->
            <table class="b-bottom">
                <tr>
                    <td class="section-header">1. DATOS DE LA MUESTRA</td>
                </tr>
                <tr>
                    <td class="sub-header">1.1 DENOMINACIÓN-DESCRIPCIÓN E IDENTIFICACIÓN DE LA MUESTRA</td>
                </tr>
                <tr>
                    <td style="padding: 0 5px 2px 20pt;">
                        <div style="color: #4169e1; font-weight: bold; font-size: 7.5pt; margin-bottom: 1px;">Naturaleza de la muestra</div>
                        <div>
                            ' . $cb(in_array('Concreto', $naturalezaChecked), 'Concreto') . '
                            ' . $cb(in_array('Bloques', $naturalezaChecked), 'Bloques') . '
                            ' . $cb(in_array('Suelo', $naturalezaChecked), 'Suelo') . '
                            ' . $cb(in_array('Adoquines', $naturalezaChecked), 'Adoquines') . '
                            ' . $cb(in_array('Agregados', $naturalezaChecked), 'Agregados') . '
                            ' . $cb(in_array('Otros materiales', $naturalezaChecked) || in_array('Otros', $naturalezaChecked), 'Otros materiales') . '
                        </div>
                    </td>
                </tr>
                <tr>
                    <td style="padding: 2px 5px 1px 20pt;">
                        <div style="color: #4169e1; font-weight: bold; font-size: 7.5pt;">Procedencia/ Punto de muestreo:</div>
                        <div style="color: #4169e1; font-size: 6.8pt; margin-bottom: 1px;">Describir la ubicación del punto donde se tomó la muestra asi como la ubicación del municipio o comarca.</div>
                        <div style="font-size: 7.5pt; color: #000; text-transform: uppercase;">' . htmlspecialchars($hoja['procedencia_punto_muestreo'] ?? '', ENT_QUOTES, 'UTF-8') . '</div>
                    </td>
                </tr>
                <tr>
                    <td style="padding: 2px 5px 1px 20pt;">
                        <table style="font-size: 7.8pt;">
                            <tr>
                                <td style="width: 195px; color: #000;">Persona quien tomó la muestra:</td>
                                <td class="underline-cell">' . htmlspecialchars($hoja['nombre_persona_toma_muestra'] ?? '', ENT_QUOTES, 'UTF-8') . '</td>
                            </tr>
                        </table>
                    </td>
                </tr>
                <tr>
                    <td style="padding: 1px 5px 3px 5px;">
                        <table style="font-size: 7.8pt;">
                            <tr>
                                <td style="width: 235px; color: #4169e1; font-style: italic; font-weight: bold;">1.2 Fecha y hora en que se tomó la muestra:</td>
                                <td class="underline-cell">' . htmlspecialchars($hoja['fecha_hora_toma_muestra'] ?? '', ENT_QUOTES, 'UTF-8') . '</td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>

            <!-- SECCIÓN 2: IDENTIFICACIONES PROPIAS DE LA MUESTRA -->
            <table class="b-bottom">
                <tr>
                    <td class="section-header">2. IDENTIFICACIONES PROPIAS DE LA MUESTRA</td>
                </tr>
                <tr>
                    <td style="padding: 0;">
                        <table>
                            <thead>
                                <tr>
                                    <th style="border-top:1px solid #4169e1; border-bottom:1px solid #4169e1; border-right:1px solid #4169e1; width:35%; font-size:7.5pt; color:#4169e1; text-align:center; padding:2px;">Nombre de la muestra</th>
                                    <th style="border-top:1px solid #4169e1; border-bottom:1px solid #4169e1; border-right:1px solid #4169e1; width:25%; font-size:7.5pt; color:#4169e1; text-align:center; padding:2px;">Descripción</th>
                                    <th style="border-top:1px solid #4169e1; border-bottom:1px solid #4169e1; width:40%; font-size:7.5pt; color:#4169e1; text-align:center; padding:2px;">Informaciones importantes</th>
                                </tr>
                            </thead>
                            <tbody>
                                ' . $tablaMuestrasHtml . '
                            </tbody>
                        </table>
                    </td>
                </tr>
            </table>

            <!-- SECCIÓN 3: PARAMETROS SOLICITADOS -->
            <table>
                <tr>
                    <td class="section-header">3. PARAMETROS SOLICITADOS</td>
                </tr>
                <tr>
                    <td class="sub-header">3.1 MUESTRA DE CONCRETO, ADOQUINES, BLOQUES</td>
                </tr>
                <tr>
                    <td style="padding: 1px 5px 2px 20pt;">
                        ' . $cb(!empty($hoja['req_resistencia_concreto']), 'Resistencia de conc') . '
                        ' . $cb(!empty($hoja['req_resistencia_adoquin']), 'Resistencia de adoquin') . '
                        ' . $cb(!empty($hoja['req_resistencia_bloques']), 'Resistencia bloques') . '
                        ' . $cb(!empty($hoja['req_otros_concreto']), 'Otros', $hoja['req_otros_concreto'] ?? '', true) . '
                    </td>
                </tr>
                <tr>
                    <td class="sub-header">3.2 MUESTRAS DE SUELO</td>
                </tr>
                <tr>
                    <td style="padding: 1px 5px 1px 20pt;">
                        ' . $cb(!empty($hoja['req_granulometria']), 'Granulometria') . '
                        ' . $cb(!empty($hoja['req_limites_atterberg']), 'Límites de atterberg') . '
                        ' . $cb(!empty($hoja['req_humedad']), 'Humedad') . '
                        ' . $cb(!empty($hoja['req_resistencia_corte']), 'Resistencia al corte') . '
                        ' . $cb(!empty($hoja['req_clasificacion_sucs_hr']), 'Clasificación SUCS/HR') . '
                        ' . $cb(!empty($hoja['req_proctor_sm']), 'PROCTOR S/M') . '
                    </td>
                </tr>
                <tr>
                    <td style="padding: 1px 5px 2px 20pt;">
                        ' . $cb(!empty($hoja['req_infiltracion']), 'Infiltración') . '
                        ' . $cb(!empty($hoja['req_cbr']), 'CBR') . '
                        ' . $cb(!empty($hoja['req_densidad']), 'Densidad') . '
                        ' . $cb(!empty($hoja['req_otros_suelo']), 'Otros', $hoja['req_otros_suelo'] ?? '', true) . '
                    </td>
                </tr>
                <tr>
                    <td class="section-header" style="padding-top: 1px;">3.3 OTROS MATERIALES</td>
                </tr>
                <tr>
                    <td style="padding: 1px 5px 1px 18pt;">
                        ' . $cb(!empty($hoja['req_otros_materiales']), 'Otro', '') . '
                        <span style="display:inline-block; border-bottom:1px solid #4169e1; width:85%; vertical-align:middle;">&nbsp;</span>
                    </td>
                </tr>
                <tr>
                    <td style="padding: 1px 5px 0 5px; font-size: 7.5pt; color: #4169e1;">
                        * Si seleccionó la casilla otros, favor decir que análisis necesita
                    </td>
                </tr>
                <tr>
                    <td style="padding: 0 5px 2px 18pt; font-size: 7.8pt; color: #000;">
                        ' . htmlspecialchars(!empty($hoja['descripcion_otros_analisis']) ? $hoja['descripcion_otros_analisis'] : 'No Aplica', ENT_QUOTES, 'UTF-8') . '
                    </td>
                </tr>
                <tr>
                    <td style="padding: 1px 5px 0 5px; font-size: 7.5pt; color: #4169e1;">
                        Analisis adicionales
                    </td>
                </tr>
                <tr>
                    <td style="padding: 0 5px 2px 18pt; font-size: 7.8pt; color: #000;">
                        ' . htmlspecialchars(!empty($hoja['analisis_adicionales']) ? $hoja['analisis_adicionales'] : 'No Aplica', ENT_QUOTES, 'UTF-8') . '
                    </td>
                </tr>
                <tr>
                    <td style="padding: 1px 5px 0 5px; font-size: 7.5pt; color: #4169e1;">
                        Observaciones
                    </td>
                </tr>
                <tr>
                    <td style="padding: 0 5px 3px 5px; font-size: 7.8pt; color: #000;">
                        ' . htmlspecialchars(!empty($hoja['observaciones']) ? $hoja['observaciones'] : 'NINGUNA', ENT_QUOTES, 'UTF-8') . '
                    </td>
                </tr>
            </table>

            <!-- FOOTER FIRMAS -->
            <table style="border-top: 1px solid #4169e1;">
                <tr>
                    <td style="width: 50%; text-align: center; vertical-align: bottom; padding: 14px 5px 2px 5px;" class="b-right">
                        <div style="font-weight: normal; font-size: 8pt; color: #000; margin-bottom: 1px;">
                            ' . htmlspecialchars($hoja['nombre_recibe_cycsa'] ?? '', ENT_QUOTES, 'UTF-8') . '
                        </div>
                    </td>
                    <td style="width: 50%; text-align: center; vertical-align: bottom; padding: 14px 5px 2px 5px;">
                        <div style="font-weight: normal; font-size: 8pt; color: #000; margin-bottom: 1px;">
                            ' . htmlspecialchars($hoja['nombre_empresa_o_cliente'] ?? '', ENT_QUOTES, 'UTF-8') . '
                        </div>
                    </td>
                </tr>
                <tr>
                    <td style="width: 50%; text-align: center; padding: 2px 4px 3px 4px; font-size: 7pt; color: #4169e1; font-weight: bold; border-top: 1px solid #4169e1;" class="b-right">
                        PERSONA DE CYCSA QUIEN RECIBE LA MUESTRA
                    </td>
                    <td style="width: 50%; text-align: center; padding: 2px 4px 3px 4px; font-size: 7pt; color: #4169e1; font-weight: bold; border-top: 1px solid #4169e1;">
                        FIRMA DEL CLIENTE
                    </td>
                </tr>
                <tr>
                    <td colspan="2" style="border-top: 1px solid #4169e1; padding: 2px 4px; font-size: 6.5pt; color: #4169e1; line-height: 1.15; text-align: justify;">
                        *.- Con este documento doy fe, que todo lo escrito lo he revisado y que he quedado de mutuo acuerdo de los servicios que me ofrecerá CYCSA en la muestra. Cualquier cambio deberá ser notificado previo a CYCSA de cualquier forma escrita para su debido registro
                    </td>
                </tr>
            </table>
        </div>
    </body>
    </html>';

    $dompdf->loadHtml($html);
    $dompdf->render();

    agregarNumeracionPaginasDompdf($dompdf, 'Página {PAGE_NUM} de {PAGE_COUNT}', 14, 25, 8.5, [0.06, 0.20, 0.53], true);

    return $dompdf->output();
}

/**
 * LIMS ISO/IEC 17025: Limpia el código de muestra quitando sufijos de réplica (CR) o repetición (C1, C2...)
 * para emitir el informe oficial al cliente con el código base (Paso 18).
 */
function obtenerCodigoLimpioInforme(string $codigoMuestra): string {
    return preg_replace('/(CR|C\d+)$/i', '', trim($codigoMuestra));
}

/**
 * LIMS ISO/IEC 17025: Genera el código para réplicas de calidad (CR) o repeticiones (C1, C2...) (Pasos 14 y 17).
 */
function generarCodigoCalidadLIMS(string $codigoBase, string $tipo = 'replica', int $numeroRepeticion = 1): string {
    $codigoLimpio = obtenerCodigoLimpioInforme($codigoBase);
    if (strtolower($tipo) === 'replica') {
        return $codigoLimpio . 'CR';
    }
    return $codigoLimpio . 'C' . max(1, $numeroRepeticion);
}

/**
 * Codifica un ID numérico de forma reversible (Hashids).
 */
/**
 * Determina de forma robusta la condición comercial ('contado' o 'credito') a partir
 * de la condición de pago o texto libre registrado (ej. 'Crédito 30 días', 'Contra entrega').
 * Regla: Si contiene explícitamente 'contado' o 'contra entrega' es 'contado'; cualquier otro
 * texto libre (ej. crédito personalizado con días) se clasifica como 'credito'.
 */
function determinarCondicionComercial(?string $texto): string {
    if ($texto === null || trim($texto) === '') {
        return 'contado';
    }
    $normalizado = mb_strtolower(trim($texto), 'UTF-8');
    if (str_contains($normalizado, 'contado') || str_contains($normalizado, 'contra entrega') || str_contains($normalizado, 'contra-entrega')) {
        return 'contado';
    }
    return 'credito';
}

/**
 * Resuelve de forma infalible la plantilla Markdown oficial correspondiente a un ensayo técnico,
 * evitando que ensayos de compactación / in situ (ASTM D6938, D1556, D5030) caigan accidentalmente
 * en la tabla genérica de compresión (resistencia_de_concreto.md).
 */
function resolverArchivoMarkdownEnsayo(array $detalle): string {
    $texto = mb_strtolower(
        ($detalle['norma_astm'] ?? '') . ' ' .
        ($detalle['descripcion_ensayo'] ?? '') . ' ' .
        ($detalle['nombre_comercial'] ?? '') . ' ' .
        ($detalle['nombre_ensayo'] ?? '') . ' ' .
        ($detalle['ensayo_servicio'] ?? ''),
        'UTF-8'
    );

    // 1. ASTM D6938 / Densímetro nuclear (CYCSA-RT-FM-22 B, PE-25)
    if (str_contains($texto, 'd6938') || str_contains($texto, 'd 6938') || str_contains($texto, 'densimetro') || str_contains($texto, 'densímetro')) {
        return 'compactacion_densimetro_nuclear.md';
    }

    // 2. ASTM D1556 / Cono de arena (CYCSA-RT-FM-22 B, PE-20)
    if (str_contains($texto, 'd1556') || str_contains($texto, 'd 1556') || str_contains($texto, 'cono de arena')) {
        return 'formato_de_compactacion_por_cono_de_arena.md';
    }

    // 3. ASTM D5030 / Reemplazo de agua (CYCSA-RT-FM-22 B, PE-46)
    if (str_contains($texto, 'd5030') || str_contains($texto, 'd 5030') || str_contains($texto, 'reemplazo de agua')) {
        return 'formato_de_compactacion_por_reemplazo_de_agua_no_acreditado.md';
    }

    // 4. ASTM D698 / D1557 / Proctor Estándar o Modificado (CYCSA-RT-FM-22 C, PE-18 / PE-19)
    if (str_contains($texto, 'd698') || str_contains($texto, 'd 698') || str_contains($texto, 'd1557') || str_contains($texto, 'd 1557') || str_contains($texto, 'proctor')) {
        $mdActualProctor = trim((string)($detalle['archivo_markdown'] ?? ''));
        if ($mdActualProctor === 'proctor_modificado.md') {
            return 'proctor_modificado.md';
        }
        return 'proctor_estandar.md';
    }

    // 5. Si ya viene asignado un archivo markdown válido y no es una asociación errónea
    $mdActual = trim((string)($detalle['archivo_markdown'] ?? ''));
    if ($mdActual !== '') {
        return $mdActual;
    }

    return 'resistencia_de_concreto.md';
}

/**
 * Determina si un ensayo o ítem corresponde estrictamente a compactación / densidad in situ
 * (Densímetro Nuclear, Cono de Arena, Reemplazo de Agua) en donde no se emite solicitud de
 * muestras de laboratorio físicas, sino que pasa directo a Operaciones para llenado de matriz técnica.
 * NOTA ISO 17025: Proctor (ASTM D698/D1557) es un ensayo de laboratorio y NO es in situ;
 * requiere formalmente recepción y custodia de muestras en laboratorio (MS-XXXX-26).
 */
function esItemCompactacion(array $item): bool {
    $texto = mb_strtolower(
        ($item['descripcion_ensayo'] ?? '') . ' ' . 
        ($item['nombre_comercial'] ?? '') . ' ' . 
        ($item['nombre_ensayo'] ?? '') . ' ' . 
        ($item['norma_astm'] ?? '') . ' ' . 
        ($item['formato_nombre'] ?? '') . ' ' .
        ($item['ensayo_servicio'] ?? ''),
        'UTF-8'
    );

    // Proctor es ensayo de suelos en laboratorio, descartar explícitamente como in situ
    if (str_contains($texto, 'proctor') || str_contains($texto, 'd698') || str_contains($texto, 'd1557')) {
        return false;
    }

    $formatoId = (int)($item['formato_id'] ?? 0);
    // Formatos técnicos in situ: 1 (Densímetro Nuclear), 3 (Cono de Arena), 4 (Reemplazo de Agua)
    if (in_array($formatoId, [1, 3, 4], true)) {
        return true;
    }
    
    $archivoMd = $item['archivo_markdown'] ?? '';
    if (in_array($archivoMd, [
        'compactacion_densimetro_nuclear.md',
        'formato_de_compactacion_por_cono_de_arena.md',
        'formato_de_compactacion_por_reemplazo_de_agua_no_acreditado.md'
    ], true)) {
        return true;
    }
    
    $patronesInSitu = [
        'cono de arena', 'densimetro', 'densímetro', 'reemplazo de agua', 'd1556', 'd6938', 'd5030'
    ];
    
    foreach ($patronesInSitu as $p) {
        if (str_contains($texto, $p)) {
            return true;
        }
    }
    
    return false;
}

/**
 * Determina si una Orden de Servicio está compuesta únicamente por ensayos de compactación / in situ.
 */
function esOrdenSoloCompactacion(array $items): bool {
    if (empty($items)) return false;
    foreach ($items as $it) {
        if (!esItemCompactacion($it)) {
            return false;
        }
    }
    return true;
}

/**
 * Resuelve la Hoja de Solicitud (CYCSA-RT-FM-13) correspondiente a un ítem/detalle de cotización en una O/S.
 * Prioriza la hoja vinculada formalmente a id_detalle_cotizacion (Migración 029+).
 * Si es una O/S con hojas legadas donde id_detalle_cotizacion es NULL, realiza fallback a MIN(id) de esa O/S.
 */
/**
 * Verifica si la tabla hojas_matrices_resultados (Migración 043) existe en la BD activa.
 */
if (!function_exists('tablaHojasMatricesDisponible')) {
    function tablaHojasMatricesDisponible(PDO $db): bool {
        try {
            $stmt = $db->query("SHOW TABLES LIKE 'hojas_matrices_resultados'");
            return (bool)($stmt && $stmt->fetchColumn());
        } catch (\Throwable $e) {
            return false;
        }
    }
}

/**
 * Crea de forma idempotente un registro independiente en hojas_matrices_resultados por cada
 * producto (id_detalle_cotizacion) al que se le hayan asignado muestras en una Hoja RT-FM-13.
 * Antes de crear una nueva hoja para un producto que ya tenía resultados legados en cotizacion_detalles,
 * respalda los resultados legados en la hoja anterior para preservar su aislamiento.
 *
 * @return array<int> Lista de id_detalle_cotizacion aprovisionados para esta hoja.
 */
if (!function_exists('asegurarMatricesPorHojaYProductos')) {
    function asegurarMatricesPorHojaYProductos(PDO $db, int $idOs, int $idHoja): array {
        if ($idOs <= 0 || $idHoja <= 0 || !tablaHojasMatricesDisponible($db)) {
            return [];
        }

        $detallesIds = [];
        try {
            $stmtHsd = $db->prepare("
                SELECT DISTINCT id_detalle_cotizacion
                FROM hojas_solicitud_detalles
                WHERE id_hoja_solicitud = :hid
                  AND id_detalle_cotizacion IS NOT NULL AND id_detalle_cotizacion > 0
                ORDER BY id_detalle_cotizacion ASC
            ");
            $stmtHsd->execute(['hid' => $idHoja]);
            foreach ($stmtHsd->fetchAll(PDO::FETCH_COLUMN) as $did) {
                if ((int)$did > 0) {
                    $detallesIds[(int)$did] = true;
                }
            }
        } catch (\Throwable $e) {
        }

        if (empty($detallesIds)) {
            try {
                $stmtHs = $db->prepare("SELECT id_detalle_cotizacion, muestras_json FROM hojas_solicitud WHERE id = :hid LIMIT 1");
                $stmtHs->execute(['hid' => $idHoja]);
                $hsRow = $stmtHs->fetch(PDO::FETCH_ASSOC);
                if ($hsRow) {
                    if (!empty($hsRow['id_detalle_cotizacion'])) {
                        $detallesIds[(int)$hsRow['id_detalle_cotizacion']] = true;
                    }
                    $mJson = json_decode((string)($hsRow['muestras_json'] ?? '[]'), true) ?: [];
                    foreach ($mJson as $mItem) {
                        if (is_array($mItem) && !empty($mItem['id_detalle_cotizacion'])) {
                            $detallesIds[(int)$mItem['id_detalle_cotizacion']] = true;
                        }
                    }
                }
            } catch (\Throwable $e) {
            }
        }

        if (empty($detallesIds)) {
            return [];
        }

        $listaIds = array_keys($detallesIds);
        $stmtChkHmr = $db->prepare("SELECT COUNT(*) FROM hojas_matrices_resultados WHERE id_detalle_cotizacion = :id_det");
        $stmtLegacyJson = $db->prepare("SELECT resultados_json FROM cotizacion_detalles WHERE id = :id_det LIMIT 1");
        $stmtPrevHoja = $db->prepare("
            SELECT hs.id
            FROM hojas_solicitud hs
            LEFT JOIN hojas_solicitud_detalles hsd ON hsd.id_hoja_solicitud = hs.id
            WHERE hs.id_os = :id_os
              AND hs.id != :id_hoja
              AND (hs.id_detalle_cotizacion = :d1 OR hsd.id_detalle_cotizacion = :d2)
            ORDER BY hs.id ASC
            LIMIT 1
        ");
        $stmtIns = $db->prepare("
            INSERT IGNORE INTO hojas_matrices_resultados (id_os, id_hoja, id_detalle_cotizacion, resultados_json)
            VALUES (:id_os, :id_hoja, :id_det, :rjson)
        ");

        foreach ($listaIds as $idDet) {
            // Backfill seguro: si una hoja anterior ya tenía resultados en cotizacion_detalles y aún no estaba en hojas_matrices_resultados
            $stmtChkHmr->execute(['id_det' => $idDet]);
            if ((int)$stmtChkHmr->fetchColumn() === 0) {
                $stmtLegacyJson->execute(['id_det' => $idDet]);
                $legacyJson = $stmtLegacyJson->fetchColumn();
                if (is_string($legacyJson) && trim($legacyJson) !== '' && trim($legacyJson) !== '[]') {
                    $stmtPrevHoja->execute([
                        'id_os' => $idOs,
                        'id_hoja' => $idHoja,
                        'd1' => $idDet,
                        'd2' => $idDet,
                    ]);
                    $prevHojaId = (int)$stmtPrevHoja->fetchColumn();
                    if ($prevHojaId > 0) {
                        $stmtIns->execute([
                            'id_os' => $idOs,
                            'id_hoja' => $prevHojaId,
                            'id_det' => $idDet,
                            'rjson' => $legacyJson,
                        ]);
                    }
                }
            }

            // Crear la nueva entrada limpia para (id_hoja, id_detalle_cotizacion)
            $stmtIns->execute([
                'id_os' => $idOs,
                'id_hoja' => $idHoja,
                'id_det' => $idDet,
                'rjson' => null,
            ]);
        }

        return $listaIds;
    }
}

/**
 * Obtiene el JSON de resultados de una matriz específica por (id_detalle_cotizacion, id_hoja).
 * Si id_hoja > 0 y existe fila en hojas_matrices_resultados, esa es la única fuente de verdad (aislada por RT-FM-13).
 */
if (!function_exists('obtenerResultadosJsonMatriz')) {
    function obtenerResultadosJsonMatriz(PDO $db, int $idDetalle, int $idHoja = 0, ?string $fallbackJson = null): ?string {
        if ($idHoja > 0 && $idDetalle > 0 && tablaHojasMatricesDisponible($db)) {
            try {
                $stmt = $db->prepare("SELECT resultados_json FROM hojas_matrices_resultados WHERE id_hoja = :hid AND id_detalle_cotizacion = :did LIMIT 1");
                $stmt->execute(['hid' => $idHoja, 'did' => $idDetalle]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($row !== false) {
                    return $row['resultados_json'] !== null ? (string)$row['resultados_json'] : null;
                }
                // Si ya existen filas de OTRAS hojas para este detalle, esta hoja nueva NO debe heredar el JSON legado
                $stmtOtras = $db->prepare("SELECT COUNT(*) FROM hojas_matrices_resultados WHERE id_detalle_cotizacion = :did AND id_hoja != :hid");
                $stmtOtras->execute(['did' => $idDetalle, 'hid' => $idHoja]);
                if ((int)$stmtOtras->fetchColumn() > 0) {
                    return null;
                }
            } catch (\Throwable $e) {
            }
        }

        if ($fallbackJson !== null) {
            return $fallbackJson;
        }
        if ($idDetalle > 0) {
            try {
                $stmtCd = $db->prepare("SELECT resultados_json FROM cotizacion_detalles WHERE id = :did LIMIT 1");
                $stmtCd->execute(['did' => $idDetalle]);
                $val = $stmtCd->fetchColumn();
                return $val !== false && $val !== null ? (string)$val : null;
            } catch (\Throwable $e) {
            }
        }
        return null;
    }
}

/**
 * Guarda el JSON de resultados de una matriz en hojas_matrices_resultados para (id_hoja, id_detalle_cotizacion),
 * manteniendo retrocompatibilidad con cotizacion_detalles.resultados_json cuando es la única hoja o no hay id_hoja.
 */
if (!function_exists('guardarResultadosJsonMatriz')) {
    function guardarResultadosJsonMatriz(PDO $db, int $idOs, int $idDetalle, int $idHoja, string $jsonFinal): void {
        if ($idDetalle <= 0) {
            return;
        }
        $escribirEnCd = true;
        if ($idHoja > 0 && tablaHojasMatricesDisponible($db)) {
            if ($idOs <= 0) {
                try {
                    $stOs = $db->prepare("SELECT id_os FROM hojas_solicitud WHERE id = :hid LIMIT 1");
                    $stOs->execute(['hid' => $idHoja]);
                    $idOs = (int)$stOs->fetchColumn();
                } catch (\Throwable $e) {
                }
            }
            try {
                $stmtUp = $db->prepare("
                    INSERT INTO hojas_matrices_resultados (id_os, id_hoja, id_detalle_cotizacion, resultados_json)
                    VALUES (:id_os, :id_hoja, :id_det, :rjson)
                    ON DUPLICATE KEY UPDATE resultados_json = VALUES(resultados_json), updated_at = CURRENT_TIMESTAMP
                ");
                $stmtUp->execute([
                    'id_os' => $idOs,
                    'id_hoja' => $idHoja,
                    'id_det' => $idDetalle,
                    'rjson' => $jsonFinal,
                ]);

                // Solo sincronizar cotizacion_detalles si esta es la única hoja asociada a este detalle (evita pisar hojas anteriores)
                $stmtCnt = $db->prepare("SELECT COUNT(*) FROM hojas_matrices_resultados WHERE id_detalle_cotizacion = :did");
                $stmtCnt->execute(['did' => $idDetalle]);
                $escribirEnCd = ((int)$stmtCnt->fetchColumn() <= 1);
            } catch (\Throwable $e) {
                $escribirEnCd = true;
            }
        }

        if ($escribirEnCd) {
            $stmtCd = $db->prepare("UPDATE cotizacion_detalles SET resultados_json = :json WHERE id = :id");
            $stmtCd->execute(['json' => $jsonFinal, 'id' => $idDetalle]);
        }
    }
}

/**
 * Resuelve la Hoja de Solicitud (CYCSA-RT-FM-13) correspondiente a un ítem/detalle de cotización en una O/S.
 * Si se pasa $idHojaExplicito > 0, retorna exactamente esa hoja RT-FM-13 de la O/S.
 * Prioriza la hoja vinculada formalmente a id_detalle_cotizacion (Migración 029+) o a muestras en hojas_solicitud_detalles.
 */
function resolverHojaPorDetalle(PDO $db, int $idOs, int $idDetalle, int $idHojaExplicito = 0): ?array {
    if ($idOs <= 0) return null;

    if ($idHojaExplicito > 0) {
        $stmtExp = $db->prepare("SELECT * FROM hojas_solicitud WHERE id = :hid AND id_os = :id_os LIMIT 1");
        $stmtExp->execute(['hid' => $idHojaExplicito, 'id_os' => $idOs]);
        $hojaExp = $stmtExp->fetch(PDO::FETCH_ASSOC);
        if ($hojaExp) {
            return $hojaExp;
        }
    }

    if ($idDetalle > 0) {
        $stmt = $db->prepare("SELECT * FROM hojas_solicitud WHERE id_os = :id_os AND id_detalle_cotizacion = :id_det ORDER BY id ASC LIMIT 1");
        $stmt->execute(['id_os' => $idOs, 'id_det' => $idDetalle]);
        $hoja = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($hoja) {
            return $hoja;
        }

        // Migración 042+: Hoja multi-producto donde las muestras se asignan por fila en hojas_solicitud_detalles
        try {
            $stmtMulti = $db->prepare("
                SELECT hs.*
                FROM hojas_solicitud hs
                INNER JOIN hojas_solicitud_detalles hsd ON hsd.id_hoja_solicitud = hs.id
                WHERE hs.id_os = :id_os AND hsd.id_detalle_cotizacion = :id_det
                ORDER BY hs.id ASC
                LIMIT 1
            ");
            $stmtMulti->execute(['id_os' => $idOs, 'id_det' => $idDetalle]);
            $hojaMulti = $stmtMulti->fetch(PDO::FETCH_ASSOC);
            if ($hojaMulti) {
                return $hojaMulti;
            }
        } catch (\Throwable $e) {
            // Retrocompatibilidad si aún no existe columna id_detalle_cotizacion en hojas_solicitud_detalles
        }
    }

    // Fallback retrocompatible para hojas multi-producto o anteriores a la migración 029
    $stmtFallback = $db->prepare("SELECT * FROM hojas_solicitud WHERE id_os = :id_os AND id_detalle_cotizacion IS NULL ORDER BY id ASC LIMIT 1");
    $stmtFallback->execute(['id_os' => $idOs]);
    $hojaLegacy = $stmtFallback->fetch(PDO::FETCH_ASSOC);
    if ($hojaLegacy) {
        return $hojaLegacy;
    }

    // Si aún no encuentra y sólo hay una única hoja en toda la O/S, retornar esa única hoja
    $stmtUnica = $db->prepare("SELECT * FROM hojas_solicitud WHERE id_os = :id_os ORDER BY id ASC LIMIT 1");
    $stmtUnica->execute(['id_os' => $idOs]);
    return $stmtUnica->fetch(PDO::FETCH_ASSOC) ?: null;
}

if (!function_exists('obtenerMuestrasHojaParaDetalle')) {
    /**
     * Obtiene las muestras asignadas a un ítem específico (cotizacion_detalles.id) dentro de una O/S.
     * Cuando se indica $hoja (con id > 0), aísla estrictamente las muestras de esa RT-FM-13 para que
     * cada nueva RT-FM-13 genere su propia recepción y matriz sin mezclar muestras de entregas anteriores.
     */
    function obtenerMuestrasHojaParaDetalle(PDO $db, int $idOs, int $idDetalle, ?array $hoja = null): array {
        if ($idOs <= 0) {
            return [];
        }

        $idHojaEspecifica = ($hoja && !empty($hoja['id'])) ? (int)$hoja['id'] : 0;

        // 1. Si se especificó una hoja RT-FM-13 concreta, filtrar estrictamente esa hoja + producto
        if ($idHojaEspecifica > 0 && $idDetalle > 0) {
            try {
                $stmtAsigHoja = $db->prepare("
                    SELECT hsd.codigo_muestra, hsd.descripcion_ubicacion, hsd.observacion_edad, hsd.datos_recepcion_json,
                           hsd.id_hoja_solicitud, hsd.id_detalle_cotizacion
                    FROM hojas_solicitud_detalles hsd
                    WHERE hsd.id_hoja_solicitud = :hid AND hsd.id_detalle_cotizacion = :id_det
                    ORDER BY hsd.orden ASC, hsd.id ASC
                ");
                $stmtAsigHoja->execute(['hid' => $idHojaEspecifica, 'id_det' => $idDetalle]);
                $filasAsigHoja = $stmtAsigHoja->fetchAll(PDO::FETCH_ASSOC);
                if (!empty($filasAsigHoja)) {
                    return $filasAsigHoja;
                }
            } catch (\Throwable $e) {
            }
        }

        // 2. Si no se especificó hoja, buscar muestras explícitamente asignadas a este id_detalle_cotizacion en la O/S
        if ($idHojaEspecifica <= 0 && $idDetalle > 0) {
            try {
                $stmtAsig = $db->prepare("
                    SELECT hsd.codigo_muestra, hsd.descripcion_ubicacion, hsd.observacion_edad, hsd.datos_recepcion_json,
                           hsd.id_hoja_solicitud, hsd.id_detalle_cotizacion
                    FROM hojas_solicitud_detalles hsd
                    INNER JOIN hojas_solicitud hs ON hs.id = hsd.id_hoja_solicitud
                    WHERE hs.id_os = :id_os AND hsd.id_detalle_cotizacion = :id_det
                    ORDER BY hs.id ASC, hsd.orden ASC, hsd.id ASC
                ");
                $stmtAsig->execute(['id_os' => $idOs, 'id_det' => $idDetalle]);
                $filasAsig = $stmtAsig->fetchAll(PDO::FETCH_ASSOC);
                if (!empty($filasAsig)) {
                    return $filasAsig;
                }
            } catch (\Throwable $e) {
                // Retrocompatibilidad si no existe la columna
            }
        }

        // 2. Fallback por hoja resuelta (hojas 1-a-1 o muestras todavía sin asignar)
        $hojaRef = $hoja ?: resolverHojaPorDetalle($db, $idOs, $idDetalle);
        if (!$hojaRef || empty($hojaRef['id'])) {
            return [];
        }
        $idHojaRef = (int)$hojaRef['id'];

        try {
            $chkCol = $db->query("SHOW COLUMNS FROM hojas_solicitud_detalles LIKE 'id_detalle_cotizacion'");
            $tieneCol = (bool)($chkCol && $chkCol->fetch(PDO::FETCH_ASSOC));
            if ($tieneCol && $idDetalle > 0) {
                $stmtHsd = $db->prepare("
                    SELECT codigo_muestra, descripcion_ubicacion, observacion_edad, datos_recepcion_json, id_hoja_solicitud, id_detalle_cotizacion
                    FROM hojas_solicitud_detalles
                    WHERE id_hoja_solicitud = :hid
                      AND (id_detalle_cotizacion IS NULL OR id_detalle_cotizacion = 0 OR id_detalle_cotizacion = :id_det)
                    ORDER BY orden ASC, id ASC
                ");
                $stmtHsd->execute(['hid' => $idHojaRef, 'id_det' => $idDetalle]);
            } else {
                $stmtHsd = $db->prepare("
                    SELECT codigo_muestra, descripcion_ubicacion, observacion_edad, datos_recepcion_json, id_hoja_solicitud
                    FROM hojas_solicitud_detalles
                    WHERE id_hoja_solicitud = :hid
                    ORDER BY orden ASC, id ASC
                ");
                $stmtHsd->execute(['hid' => $idHojaRef]);
            }
            $filasHsd = $stmtHsd->fetchAll(PDO::FETCH_ASSOC);
            if (!empty($filasHsd)) {
                return $filasHsd;
            }
        } catch (\Throwable $e) {
            // Continuar con fallback JSON
        }

        // 3. Fallback a muestras_json
        $mList = json_decode((string)($hojaRef['muestras_json'] ?? '[]'), true) ?: [];
        $salida = [];
        foreach ($mList as $m) {
            if (!is_array($m)) continue;
            $detM = (int)($m['id_detalle_cotizacion'] ?? 0);
            if ($detM > 0 && $idDetalle > 0 && $detM !== $idDetalle) {
                continue;
            }
            $cod = trim((string)($m['nombre_muestra'] ?? ($m['codigo_muestra'] ?? '')));
            if ($cod === '') continue;
            $salida[] = [
                'codigo_muestra' => $cod,
                'descripcion_ubicacion' => trim((string)($m['descripcion'] ?? '')),
                'observacion_edad' => trim((string)($m['info_importante'] ?? '')),
                'datos_recepcion_json' => !empty($m['datos_recepcion']) ? json_encode($m['datos_recepcion'], JSON_UNESCAPED_UNICODE) : null,
                'id_hoja_solicitud' => $idHojaRef,
                'id_detalle_cotizacion' => $detM > 0 ? $detM : null,
            ];
        }
        return $salida;
    }
}

/**
 * Codifica un ID numérico de forma reversible (Hashids).
 */
function codificarId($id): string {
    if (empty($id)) return '';
    return \Cycsa\App\Helpers\HashHelper::codificar((int)$id);
}

/**
 * Decodifica un ID numérico de forma reversible. Retorna null si no es válido.
 */
function decodificarId($hash): ?int {
    if (empty($hash)) return null;
    // Si ya es un ID numérico puro (fallback de retrocompatibilidad), lo devolvemos directamente
    if (is_numeric($hash)) return (int)$hash;
    $res = \Cycsa\App\Helpers\HashHelper::decodificar((string)$hash);
    if ($res !== null && $res > 0) return $res;
    // Retrocompatibilidad con base64 simple (ej. base64_encode('1') => 'MQ==')
    $b64 = base64_decode((string)$hash, true);
    if ($b64 !== false && is_numeric($b64)) {
        return (int)$b64;
    }
    return null;
}

/**
 * Convierte un valor numérico a su representación en letras (Español / Córdobas o Dólares).
 */
function numeroALetras(float $numero, string $moneda = 'C$'): string {
    $enteros = floor($numero);
    $centavos = round(($numero - $enteros) * 100);
    
    $unidades = ['', 'un', 'dos', 'tres', 'cuatro', 'cinco', 'seis', 'siete', 'ocho', 'nueve', 'diez', 'once', 'doce', 'trece', 'catorce', 'quince', 'dieciséis', 'diecisiete', 'dieciocho', 'diecinueve'];
    $decenas = ['', 'diez', 'veinte', 'treinta', 'cuarenta', 'cincuenta', 'sesenta', 'setenta', 'ochenta', 'noventa'];
    $centenas = ['', 'ciento', 'doscientos', 'trescientos', 'cuatrocientos', 'quinientos', 'seiscientos', 'setecientos', 'ochocientos', 'novecientos'];

    $convertir3Cifras = function($n) use (&$convertir3Cifras, $unidades, $decenas, $centenas) {
        if ($n === 0) return '';
        if ($n === 100) return 'cien';
        $res = '';
        $c = floor($n / 100);
        $d = floor(($n % 100) / 10);
        $u = $n % 10;
        if ($c > 0) $res .= $centenas[$c] . ' ';
        $du = $n % 100;
        if ($du > 0) {
            if ($du < 20) {
                $res .= $unidades[$du] . ' ';
            } elseif ($du % 10 === 0) {
                $res .= $decenas[$d] . ' ';
            } elseif ($d === 2) {
                $res .= 'veinti' . $unidades[$u] . ' ';
            } else {
                $res .= $decenas[$d] . ' y ' . $unidades[$u] . ' ';
            }
        }
        return trim($res);
    };

    if ($enteros == 0) {
        $letras = 'cero';
    } elseif ($enteros < 1000) {
        $letras = $convertir3Cifras($enteros);
    } elseif ($enteros < 1000000) {
        $miles = floor($enteros / 1000);
        $resto = $enteros % 1000;
        $txtMiles = ($miles === 1.0 || $miles === 1) ? 'mil' : $convertir3Cifras($miles) . ' mil';
        $letras = trim($txtMiles . ' ' . $convertir3Cifras($resto));
    } else {
        $millones = floor($enteros / 1000000);
        $restoMill = $enteros % 1000000;
        $miles = floor($restoMill / 1000);
        $resto = $restoMill % 1000;
        $txtMill = ($millones === 1.0 || $millones === 1) ? 'un millón' : $convertir3Cifras($millones) . ' millones';
        $txtMiles = ($miles > 0) ? (($miles === 1.0 || $miles === 1) ? 'mil' : $convertir3Cifras($miles) . ' mil') : '';
        $letras = trim($txtMill . ' ' . $txtMiles . ' ' . $convertir3Cifras($resto));
    }

    $nomMoneda = ($moneda === '$' || strtoupper($moneda) === 'USD') ? 'DÓLARES NETOS' : 'CÓRDOBAS NETOS';
    return mb_strtoupper($letras, 'UTF-8') . " CON " . sprintf('%02d/100', $centavos) . " " . $nomMoneda;
}

/**
 * Obtiene el estado de revisión y control de calidad de una matriz técnica (cotizacion_detalles.resultados_json).
 *
 * Ciclo de vida:
 * - pendiente: Aún no se han guardado resultados.
 * - en_revision: Guardado por el laboratorista/técnico, pendiente de revisión y aprobación por supervisión.
 * - devuelta: Observada y devuelta por el supervisor al técnico para correcciones (con motivo_devolucion).
 * - aprobada: Aprobada formalmente por el supervisor. Habilita el envío oficial al cliente y cierre de calidad.
 *
 * @param string|null $resultadosJson
 * @return array
 */
function obtenerEstadoRevisionMatriz(?string $resultadosJson): array {
    $defecto = [
        'estado' => 'pendiente',
        'estado_label' => 'PENDIENTE MATRIZ',
        'badge_clase' => 'badge-pendiente',
        'badge_bg' => '#f1f5f9',
        'badge_color' => '#475569',
        'badge_border' => '#cbd5e1',
        'badge_icono' => 'fa-solid fa-hourglass',
        'fecha_envio' => null,
        'usuario_envio' => null,
        'fecha_revision' => null,
        'usuario_revisor' => null,
        'motivo_devolucion' => null,
        'puede_enviar_cliente' => false,
        'puede_aprobar' => false,
        'puede_devolver' => false,
        'tiene_resultados' => false,
        'historial' => []
    ];

    if (empty($resultadosJson) || $resultadosJson === '[]') {
        return $defecto;
    }

    $data = json_decode($resultadosJson, true);
    if (!is_array($data)) {
        return $defecto;
    }

    $filas = isset($data['filas']) ? $data['filas'] : (isset($data[0]) ? $data : []);
    $revision = isset($data['revision']) && is_array($data['revision']) ? $data['revision'] : [];

    // Si no hay filas y no hay revisión registrada, sigue pendiente
    if (empty($filas) && empty($revision)) {
        return $defecto;
    }

    $defecto['tiene_resultados'] = true;
    $estado = $revision['estado'] ?? 'en_revision';

    switch ($estado) {
        case 'aprobada':
            $label = 'APROBADA';
            $badgeClase = 'badge-aprobada';
            $badgeBg = '#dcfce7';
            $badgeColor = '#15803d';
            $badgeBorder = '#bbf7d0';
            $badgeIcono = 'fa-solid fa-circle-check';
            $puedeEnviar = true;
            $puedeAprobar = false;
            $puedeDevolver = false; // Sellada: Una vez aprobada formalmente no se muestra botón devolver en flujo normal
            break;

        case 'devuelta':
            $label = 'DEVUELTA';
            $badgeClase = 'badge-devuelta';
            $badgeBg = '#fee2e2';
            $badgeColor = '#b91c1c';
            $badgeBorder = '#fca5a5';
            $badgeIcono = 'fa-solid fa-circle-exclamation';
            $puedeEnviar = false;
            $puedeAprobar = true;
            $puedeDevolver = false;
            break;

        case 'borrador':
            $estado = 'borrador';
            $label = 'EN CAPTURA / EJECUCIÓN';
            $badgeClase = 'badge-borrador';
            $badgeBg = '#e0f2fe';
            $badgeColor = '#0369a1';
            $badgeBorder = '#bae6fd';
            $badgeIcono = 'fa-solid fa-pen-ruler';
            $puedeEnviar = false;
            $puedeAprobar = false;
            $puedeDevolver = false;
            break;

        case 'en_revision':
        default:
            $estado = 'en_revision';
            $label = 'PENDIENTE DE REVISIÓN';
            $badgeClase = 'badge-revision';
            $badgeBg = '#fef3c7';
            $badgeColor = '#b45309';
            $badgeBorder = '#fde68a';
            $badgeIcono = 'fa-solid fa-clock-rotate-left';
            $puedeEnviar = false;
            $puedeAprobar = true;
            $puedeDevolver = true;
            break;
    }

    return [
        'estado' => $estado,
        'estado_label' => $label,
        'badge_clase' => $badgeClase,
        'badge_bg' => $badgeBg,
        'badge_color' => $badgeColor,
        'badge_border' => $badgeBorder,
        'badge_icono' => $badgeIcono,
        'fecha_envio' => $revision['fecha_envio'] ?? null,
        'usuario_envio' => $revision['usuario_envio'] ?? null,
        'fecha_revision' => $revision['fecha_revision'] ?? null,
        'usuario_revisor' => $revision['usuario_revisor'] ?? null,
        'motivo_devolucion' => $revision['motivo_devolucion'] ?? null,
        'puede_enviar_cliente' => $puedeEnviar,
        'puede_aprobar' => $puedeAprobar,
        'puede_devolver' => $puedeDevolver,
        'tiene_resultados' => true,
        'historial' => $revision['historial'] ?? []
    ];
}

/**
 * Devuelve la columna que contiene el código oficial de la muestra.
 */
function obtenerColumnaCodigoMuestra(array $fila): ?string {
    foreach (['Código laboratorio', 'Codigo laboratorio', 'codigo_lab', 'codigo_muestra', 'Muestra', 'muestra', 'Código Muestra', 'Codigo Muestra'] as $columna) {
        if (array_key_exists($columna, $fila)) {
            return $columna;
        }
    }

    return null;
}

/**
 * Indica si una fila corresponde a una réplica interna de Control de Calidad.
 */
function esFilaReplicaMatriz(array $fila): bool {
    if (!empty($fila['_es_replica'])) {
        return true;
    }
    $columna = obtenerColumnaCodigoMuestra($fila);
    $codigo = $columna !== null ? trim((string)($fila[$columna] ?? '')) : '';
    return $codigo !== '' && preg_match('/-CR$/i', $codigo) === 1;
}

/**
 * Filtra las réplicas internas para documentos, PDF y comunicaciones al cliente.
 */
function filtrarFilasPublicasMatriz(array $filas): array {
    return array_values(array_filter($filas, static function ($fila): bool {
        if (!is_array($fila) || esFilaReplicaMatriz($fila)) {
            return false;
        }
        if (!empty($fila['_anulada']) || strtolower(trim((string)($fila['estado'] ?? ''))) === 'anulada') {
            return false;
        }
        return true;
    }));
}

/**
 * Extrae el código base de muestra sin sufijo de versión ni réplica (ej. MC-0001-26-1 -> MC-0001-26).
 */
function normalizarCodigoMuestraBasePHP(string $codigo): string {
    $cod = strtoupper(trim($codigo));
    if ($cod === '') {
        return '';
    }
    if (preg_match('/^([A-Z]{2,3}-\d+-\d{2,4})(?:-\d+)?(?:-CR)?$/i', $cod, $m)) {
        return strtoupper($m[1]);
    }
    return $cod;
}

/**
 * Aplica el versionado oficial al final de un código de muestra (MX-XXXX-26-X) cuando el formato
 * ha sido devuelto/regresado o reemitido por cambio del cliente ($versionDocumento > 1).
 * - v1 (primera emisión): sin sufijo (ej. MC-0001-26)
 * - v2 (1ª versión/devolución): sufijo -1 (ej. MC-0001-26-1)
 * - v3 (2ª versión/devolución): sufijo -2 (ej. MC-0001-26-2)
 */
function formatearCodigoMuestraVersionado(string $codigoMuestra, int $versionDocumento): string {
    $cod = trim($codigoMuestra);
    if ($cod === '' || $versionDocumento <= 1) {
        return $cod;
    }
    $sufijo = $versionDocumento - 1;
    if (preg_match('/^([A-Z]{2,3}-\d+-\d{2,4})(?:-\d+)?(-CR)?$/i', $cod, $m)) {
        $base = strtoupper($m[1]);
        $cr = !empty($m[2]) ? '-CR' : '';
        return "{$base}-{$sufijo}{$cr}";
    }
    return $cod;
}

/**
 * Aplica el sufijo de versión MX-XXXX-26-X a los códigos de muestra de todas las filas de una matriz.
 *
 * @param array<int, mixed> $filas
 * @return array<int, mixed>
 */
function aplicarVersionadoACodigosMuestrasFilas(array $filas, int $versionDocumento, ?array $codigosAfectados = null): array {
    if ($versionDocumento <= 1) {
        return $filas;
    }
    $filtroSet = null;
    if (is_array($codigosAfectados) && $codigosAfectados !== []) {
        $filtroSet = [];
        foreach ($codigosAfectados as $ca) {
            $base = strtoupper(normalizarCodigoMuestraBasePHP((string)$ca));
            if ($base !== '') {
                $filtroSet[$base] = true;
            }
        }
    }
    $clavesCodigo = ['Código laboratorio', 'Codigo laboratorio', 'Codigo Lab', 'codigo_lab', 'codigo_muestra'];
    foreach ($filas as &$fila) {
        if (!is_array($fila)) {
            continue;
        }
        foreach ($clavesCodigo as $k) {
            if (isset($fila[$k]) && is_string($fila[$k]) && trim($fila[$k]) !== '') {
                if ($filtroSet !== null) {
                    $baseActual = strtoupper(normalizarCodigoMuestraBasePHP($fila[$k]));
                    if (!isset($filtroSet[$baseActual])) {
                        continue;
                    }
                }
                $fila[$k] = formatearCodigoMuestraVersionado($fila[$k], $versionDocumento);
            }
        }
    }
    unset($fila);
    return $filas;
}

/**
 * Construye el mapa de versión por muestra específica ['MC-0002-26' => 2, ...] para una hoja,
 * identificando ÚNICAMENTE las muestras que fueron devueltas, re-ensayadas o modificadas
 * (v2 => sufijo -1, v3 => sufijo -2; las muestras no modificadas permanecen sin sufijo).
 *
 * @return array<string, int>
 */
function obtenerMapaVersionesMuestrasPorHoja(?PDO $db, int $idHoja, ?array $decResultados = null): array {
    $mapa = [];

    // 1. Versiones explícitas por muestra almacenadas en el JSON de la matriz (devoluciones selectivas)
    if (is_array($decResultados) && !empty($decResultados['muestras_versiones']) && is_array($decResultados['muestras_versiones'])) {
        foreach ($decResultados['muestras_versiones'] as $codRaw => $verRaw) {
            $base = strtoupper(normalizarCodigoMuestraBasePHP((string)$codRaw));
            $verInt = (int)$verRaw;
            if ($base !== '' && $verInt > 1) {
                $mapa[$base] = max($mapa[$base] ?? 1, $verInt);
            }
        }
    }

    if (!$db || $idHoja <= 0) {
        return $mapa;
    }

    // 2. Contabilizar devoluciones y reemisiones por muestra específica desde informes_rotura
    try {
        $stMHoja = $db->prepare("SELECT id, codigo_muestra FROM recepcion_muestras WHERE id_hoja = :hid");
        $stMHoja->execute(['hid' => $idHoja]);
        $idACodigo = [];
        foreach ($stMHoja->fetchAll(PDO::FETCH_ASSOC) ?: [] as $mr) {
            $codM = strtoupper(normalizarCodigoMuestraBasePHP((string)($mr['codigo_muestra'] ?? '')));
            if ($codM !== '') {
                $idACodigo[(int)$mr['id']] = $codM;
            }
        }

        if (!empty($idACodigo)) {
            $stInfDev = $db->prepare("
                SELECT ir.id, ir.tipo, ir.estado, ir.muestra_id, ir.muestras_ids_json, ir.observaciones_pendientes
                FROM informes_rotura ir
                JOIN recepcion_muestras rm ON rm.id = ir.muestra_id
                WHERE rm.id_hoja = :hid
                  AND (ir.estado IN ('devuelto', 'anulado') OR ir.observaciones_pendientes LIKE '%reensayo_codigos%')
                ORDER BY ir.id ASC
            ");
            $stInfDev->execute(['hid' => $idHoja]);
            $conteoDevoluciones = [];
            foreach ($stInfDev->fetchAll(PDO::FETCH_ASSOC) ?: [] as $irRow) {
                $codsAfectados = [];
                $obsPend = trim((string)($irRow['observaciones_pendientes'] ?? ''));
                if ($obsPend !== '' && str_starts_with($obsPend, '{')) {
                    $decObs = json_decode($obsPend, true);
                    if (is_array($decObs)) {
                        if (!empty($decObs['reensayo_codigos']) && is_array($decObs['reensayo_codigos'])) {
                            foreach ($decObs['reensayo_codigos'] as $rc) {
                                $b = strtoupper(normalizarCodigoMuestraBasePHP((string)$rc));
                                if ($b !== '') $codsAfectados[$b] = true;
                            }
                        } elseif (!empty($decObs['reensayo_muestra_ids']) && is_array($decObs['reensayo_muestra_ids'])) {
                            foreach ($decObs['reensayo_muestra_ids'] as $rid) {
                                $ridInt = (int)$rid;
                                if (isset($idACodigo[$ridInt])) {
                                    $codsAfectados[$idACodigo[$ridInt]] = true;
                                }
                            }
                        }
                    }
                }
                // Si el informe fue anulado por reemisión (parcial o selección) sin reensayo_codigos explícito
                if (empty($codsAfectados) && (($irRow['estado'] ?? '') === 'anulado' || ($irRow['estado'] ?? '') === 'devuelto')) {
                    $mIdsJson = json_decode((string)($irRow['muestras_ids_json'] ?? '[]'), true);
                    if (is_array($mIdsJson) && !empty($mIdsJson)) {
                        foreach ($mIdsJson as $midJ) {
                            $midJInt = (int)$midJ;
                            if (isset($idACodigo[$midJInt])) {
                                $codsAfectados[$idACodigo[$midJInt]] = true;
                            }
                        }
                    } elseif (!empty($irRow['muestra_id']) && isset($idACodigo[(int)$irRow['muestra_id']])) {
                        $codsAfectados[$idACodigo[(int)$irRow['muestra_id']]] = true;
                    }
                }
                foreach (array_keys($codsAfectados) as $codAf) {
                    $conteoDevoluciones[$codAf] = ($conteoDevoluciones[$codAf] ?? 0) + 1;
                }
            }
            foreach ($conteoDevoluciones as $codAf => $veces) {
                $verCalc = 1 + (int)$veces;
                $mapa[$codAf] = max($mapa[$codAf] ?? 1, $verCalc);
            }
        }

        // 3. Re-ensayos reales registrados en la tabla `roturas` (>1 rotura para el mismo espécimen)
        $stRotMulti = $db->prepare("
            SELECT rm.codigo_muestra, COUNT(r.id) AS total_rot
            FROM roturas r
            JOIN especimenes esp ON esp.id = r.especimen_id
            JOIN recepcion_muestras rm ON rm.id = esp.muestra_id
            WHERE rm.id_hoja = :hid
            GROUP BY rm.id, esp.id
            HAVING COUNT(r.id) > 1
        ");
        $stRotMulti->execute(['hid' => $idHoja]);
        foreach ($stRotMulti->fetchAll(PDO::FETCH_ASSOC) ?: [] as $rmRow) {
            $b = strtoupper(normalizarCodigoMuestraBasePHP((string)($rmRow['codigo_muestra'] ?? '')));
            $totR = (int)($rmRow['total_rot'] ?? 1);
            if ($b !== '' && $totR > 1) {
                $mapa[$b] = max($mapa[$b] ?? 1, $totR);
            }
        }
    } catch (\Throwable $e) {
    }

    return $mapa;
}

/**
 * Resuelve la versión efectiva de una muestra concreta:
 * - Si existe mapa selectivo de muestras modificadas, aplica sufijo (-1, -2...) ÚNICAMENTE a esas muestras.
 * - Si no existe mapa selectivo (ej. pruebas unitarias o reemisión completa heredada), usa $versionDocumentoFallback.
 */
function resolverVersionMuestraParaCodigo(string $codigoMuestra, array $mapaVersionesMuestras, int $versionDocumentoFallback = 1): int {
    if (!empty($mapaVersionesMuestras)) {
        $base = strtoupper(normalizarCodigoMuestraBasePHP($codigoMuestra));
        if ($base !== '' && isset($mapaVersionesMuestras[$base])) {
            return max(1, (int)$mapaVersionesMuestras[$base]);
        }
        return 1;
    }
    return max(1, $versionDocumentoFallback);
}

/**
 * Calcula la versión máxima efectiva entre las filas de muestras mostradas en un informe.
 */
function calcularVersionMaximaEnFilas(array $filas, array $mapaVersionesMuestras, int $versionDocumentoFallback = 1): int {
    $maxVer = 1;
    $clavesCodigo = ['Código laboratorio', 'Codigo laboratorio', 'Codigo Lab', 'codigo_lab', 'codigo_muestra'];
    foreach ($filas as $f) {
        if (!is_array($f)) continue;
        foreach ($clavesCodigo as $k) {
            if (!empty($f[$k]) && is_string($f[$k])) {
                $v = resolverVersionMuestraParaCodigo($f[$k], $mapaVersionesMuestras, $versionDocumentoFallback);
                if ($v > $maxVer) {
                    $maxVer = $v;
                }
                break;
            }
        }
    }
    if ($maxVer <= 1 && !empty($mapaVersionesMuestras)) {
        foreach ($mapaVersionesMuestras as $vMap) {
            if ((int)$vMap > $maxVer) {
                $maxVer = (int)$vMap;
            }
        }
    }
    return $maxVer;
}

/**
 * Anexa el sufijo de versión (-1, -2...) al código consecutivo del informe si aún no lo tiene.
 */
function aplicarSufijoVersionACodigoInforme(string $codigoInforme, int $versionMaxima): string {
    $cod = trim($codigoInforme);
    if ($cod === '' || $versionMaxima <= 1) {
        return $cod;
    }
    $sufijo = $versionMaxima - 1;
    if (preg_match('/-(\d+)$/', $cod, $mEnd)) {
        // Evitar confundir el año de 2 dígitos (-26) con un sufijo de versión (-1, -2)
        if (preg_match('/^(?:INF-\d{4}-\d{4}|CYCSA-INF-[A-Z]{2,3}-[0-9,\s-]*\d{4}-\d{2})-(\d+)$/i', $cod, $mVer)) {
            if ((int)$mVer[1] >= $sufijo) {
                return $cod;
            }
            return preg_replace('/-\d+$/', '-' . $sufijo, $cod);
        }
    }
    return $cod . '-' . $sufijo;
}

/**
 * Normaliza las filas de réplica de una matriz.
 * Solo admite una réplica por muestra original y fuerza el sufijo oficial -CR.
 */
function normalizarReplicasMatriz(array $filas): array {
    $codigosOriginales = [];
    foreach ($filas as $fila) {
        if (!is_array($fila)) {
            continue;
        }
        $columna = obtenerColumnaCodigoMuestra($fila);
        $codigo = $columna !== null ? trim((string)($fila[$columna] ?? '')) : '';
        $esReplica = esFilaReplicaMatriz($fila);
        if ($codigo !== '' && !$esReplica) {
            $codigosOriginales[strtoupper($codigo)] = $codigo;
        }
    }

    $resultado = [];
    $replicasAgregadas = [];
    foreach ($filas as $fila) {
        if (!is_array($fila)) {
            continue;
        }

        $columna = obtenerColumnaCodigoMuestra($fila);
        $codigo = $columna !== null ? trim((string)($fila[$columna] ?? '')) : '';
        $esReplica = esFilaReplicaMatriz($fila);
        if (!$esReplica) {
            unset($fila['_es_replica'], $fila['_muestra_origen']);
            $resultado[] = $fila;
            continue;
        }

        $origen = trim((string)($fila['_muestra_origen'] ?? preg_replace('/-CR$/i', '', $codigo)));
        $origenKey = strtoupper($origen);
        if ($columna === null || $origen === '' || !isset($codigosOriginales[$origenKey]) || isset($replicasAgregadas[$origenKey])) {
            continue;
        }

        $origenCanonico = $codigosOriginales[$origenKey];
        $fila[$columna] = $origenCanonico . '-CR';
        $fila['_es_replica'] = true;
        $fila['_muestra_origen'] = $origenCanonico;
        $resultado[] = $fila;
        $replicasAgregadas[$origenKey] = true;
    }

    return $resultado;
}

/**
 * Agrupa las filas normales y sus réplicas para el tablero de Control de Calidad.
 */
function obtenerParesControlCalidad(array $filas): array {
    $originales = [];
    $replicas = [];

    foreach (normalizarReplicasMatriz($filas) as $fila) {
        $columna = obtenerColumnaCodigoMuestra($fila);
        if ($columna === null) {
            continue;
        }
        $codigo = trim((string)($fila[$columna] ?? ''));
        if ($codigo === '') {
            continue;
        }
        if (!empty($fila['_es_replica'])) {
            $replicas[strtoupper((string)$fila['_muestra_origen'])] = $fila;
        } else {
            $originales[strtoupper($codigo)] = $fila;
        }
    }

    $pares = [];
    foreach ($replicas as $origenKey => $replica) {
        if (!isset($originales[$origenKey])) {
            continue;
        }
        $original = $originales[$origenKey];
        $columna = obtenerColumnaCodigoMuestra($original);
        $diferencias = [];
        foreach ($original as $campo => $valorOriginal) {
            if ($campo === $columna || str_starts_with((string)$campo, '_') || !array_key_exists($campo, $replica)) {
                continue;
            }
            $valorReplica = $replica[$campo];
            if (is_numeric($valorOriginal) && is_numeric($valorReplica) && (string)$valorOriginal !== '' && (string)$valorReplica !== '') {
                $base = (float)$valorOriginal;
                $rep = (float)$valorReplica;
                $diferencias[$campo] = [
                    'original' => $base,
                    'replica' => $rep,
                    'diferencia' => $rep - $base,
                    'diferencia_porcentual' => abs($base) > 0.0000001 ? (($rep - $base) / abs($base)) * 100 : null,
                ];
            }
        }
        $pares[] = [
            'codigo_original' => $original[$columna],
            'codigo_replica' => $replica[$columna],
            'original' => $original,
            'replica' => $replica,
            'diferencias' => $diferencias,
        ];
    }

    return $pares;
}

/**
 * Determina el prefijo oficial de muestra según la Orden de Servicio de CYCSA:
 * - 'MC': Muestra en Campo (requiere salida de campo / envío de técnicos).
 * - 'MS': Muestra en Sede (el cliente trae las muestras al laboratorio).
 *
 * @param array|object|null $os O datos que contengan 'requiere_muestreo' y/o 'tecnico_muestreo'
 * @return string 'MC' o 'MS'
 */
function determinarPrefijoMuestraOS($os): string {
    if (is_object($os)) {
        $os = (array)$os;
    }
    if (!is_array($os)) {
        return 'MS';
    }

    $req = $os['requiere_muestreo'] ?? null;
    $tec = trim($os['tecnico_muestreo'] ?? '');
    $progTec = trim($os['programacion_muestreo']['tecnico_nombre'] ?? '');
    $tieneProg = !empty($os['programacion_muestreo']) || !empty($os['id_pm']);

    // Si tiene técnico de campo asignado o programación formal, siempre es MC
    if (!empty($tec) || !empty($progTec) || $tieneProg) {
        return 'MC';
    }

    // Si el usuario ya definió explícitamente requiere_muestreo
    if ($req === 1 || $req === '1' || $req === true) {
        return 'MC';
    }
    if ($req === 0 || $req === '0' || $req === false) {
        return 'MS';
    }

    // Comprobar si los ensayos contratados son de campo (MC) o in situ
    $esEnsayoCampo = false;
    if (!empty($os['ensayos']) && is_array($os['ensayos'])) {
        foreach ($os['ensayos'] as $ens) {
            $cod = strtoupper(trim($ens['codigo_servicio'] ?? ($ens['codigo_hoja_campo'] ?? '')));
            $nomEns = $ens['nombre_ensayo'] ?? ($ens['descripcion_ensayo'] ?? ($ens['descripcion'] ?? ''));
            if (str_starts_with($cod, 'MC') || stripos($nomEns, 'in situ') !== false || stripos($nomEns, 'densímetro') !== false || stripos($nomEns, 'densimetro') !== false) {
                $esEnsayoCampo = true;
                break;
            }
        }
    }

    return $esEnsayoCampo ? 'MC' : 'MS';
}

/**
 * Evalúa el estado general de Control de Calidad para una matriz de ensayo según sus réplicas (-CR).
 *
 * @param string|array|null $resultadosJsonOArray
 * @return array{
 *     tiene_replicas: bool,
 *     total_pares: int,
 *     pendientes: int,
 *     conformes: int,
 *     no_conformes: int,
 *     estado: string,
 *     estado_label: string,
 *     badge_clase: string,
 *     puede_aprobar: bool,
 *     motivo_bloqueo: ?string
 * }
 */
function obtenerEstadoControlCalidadMatriz($resultadosJsonOArray): array {
    $defecto = [
        'tiene_replicas' => false,
        'total_pares' => 0,
        'pendientes' => 0,
        'conformes' => 0,
        'no_conformes' => 0,
        'estado' => 'sin_replicas',
        'estado_label' => 'Sin Réplicas',
        'badge_clase' => 'bg-secondary',
        'puede_aprobar' => true,
        'motivo_bloqueo' => null
    ];

    if (empty($resultadosJsonOArray)) {
        return $defecto;
    }

    $datos = is_array($resultadosJsonOArray)
        ? $resultadosJsonOArray
        : (json_decode((string)$resultadosJsonOArray, true) ?: []);

    if (!is_array($datos)) {
        return $defecto;
    }

    $filas = isset($datos['filas']) && is_array($datos['filas'])
        ? $datos['filas']
        : (isset($datos[0]) ? $datos : []);

    $pares = obtenerParesControlCalidad($filas);
    if (empty($pares)) {
        return $defecto;
    }

    $evaluaciones = $datos['control_calidad']['replicas'] ?? [];
    $total = count($pares);
    $pendientes = 0;
    $conformes = 0;
    $noConformes = 0;

    foreach ($pares as $par) {
        $clave = strtoupper((string)$par['codigo_original']);
        $ev = $evaluaciones[$clave]['estado'] ?? 'pendiente';
        if ($ev === 'conforme') {
            $conformes++;
        } elseif ($ev === 'no_conforme') {
            $noConformes++;
        } else {
            $pendientes++;
        }
    }

    $resultado = [
        'tiene_replicas' => true,
        'total_pares' => $total,
        'pendientes' => $pendientes,
        'conformes' => $conformes,
        'no_conformes' => $noConformes,
    ];

    if ($noConformes > 0) {
        $resultado['estado'] = 'no_conforme';
        $resultado['estado_label'] = 'CC: No Conforme';
        $resultado['badge_clase'] = 'bg-danger text-white';
        $resultado['puede_aprobar'] = false;
        $resultado['motivo_bloqueo'] = "Existen {$noConformes} réplica(s) dictaminada(s) como NO CONFORME en Control de Calidad.";
    } elseif ($pendientes > 0) {
        $resultado['estado'] = 'pendiente';
        $resultado['estado_label'] = 'CC: Pendiente';
        $resultado['badge_clase'] = 'bg-warning text-dark';
        $resultado['puede_aprobar'] = false;
        $resultado['motivo_bloqueo'] = "Existen {$pendientes} réplica(s) pendiente(s) de evaluación en Control de Calidad.";
    } else {
        $resultado['estado'] = 'conforme';
        $resultado['estado_label'] = 'CC: Conforme';
        $resultado['badge_clase'] = 'bg-success text-white';
        $resultado['puede_aprobar'] = true;
        $resultado['motivo_bloqueo'] = null;
    }

    return $resultado;
}

/**
 * Compara los pares de réplica previos y nuevos.
 * Devuelve un array de códigos originales cuyos valores numéricos han cambiado.
 */
function detectarCambiosNumericosEnParesCC(array $paresPrevios, array $paresNuevos): array {
    $prevIndex = [];
    foreach ($paresPrevios as $p) {
        $prevIndex[strtoupper((string)$p['codigo_original'])] = $p;
    }

    $modificados = [];
    foreach ($paresNuevos as $p) {
        $key = strtoupper((string)$p['codigo_original']);
        if (!isset($prevIndex[$key])) {
            $modificados[] = $key;
            continue;
        }

        $prev = $prevIndex[$key];
        $difPrev = $prev['diferencias'] ?? [];
        $difNew = $p['diferencias'] ?? [];

        if (count($difPrev) !== count($difNew)) {
            $modificados[] = $key;
            continue;
        }

        foreach ($difNew as $campo => $valsNew) {
            if (!isset($difPrev[$campo])) {
                $modificados[] = $key;
                break;
            }
            $origPrev = (float)($difPrev[$campo]['original'] ?? 0);
            $origNew = (float)($valsNew['original'] ?? 0);
            $repPrev = (float)($difPrev[$campo]['replica'] ?? 0);
            $repNew = (float)($valsNew['replica'] ?? 0);

            if (abs($origPrev - $origNew) > 0.00001 || abs($repPrev - $repNew) > 0.00001) {
                $modificados[] = $key;
                break;
            }
        }
    }

    return array_values(array_unique($modificados));
}


/**
 * Retorna el nombre legible oficial de un rol según su ID numérico o clave.
 */
function obtenerNombreRol(mixed $idRol): string {
    static $cacheRoles = null;
    if ($cacheRoles === null) {
        $cacheRoles = [
            1 => 'Administrador',
            2 => 'Vendedor',
            3 => 'Supervisor',
            4 => 'Asistente',
            5 => 'Auxiliar',
            6 => 'Laboratorio',
            7 => 'Compras',
        ];
        try {
            $db = \Cycsa\Nucleo\Conexion::obtenerInstancia();
            $stmt = $db->query("SELECT id, nombre FROM roles");
            while ($r = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                $cacheRoles[(int)$r['id']] = (string)$r['nombre'];
            }
        } catch (\Throwable $e) {}
    }
    if (is_numeric($idRol)) {
        $id = (int)$idRol;
        return $cacheRoles[$id] ?? ('Rol ' . $id);
    }
    return !empty($idRol) ? (string)$idRol : 'Sin rol';
}

/**
 * Helper Unificado de Autorización de Envío y Despacho según Condición Comercial y Estado de Pago
 *
 * @param array $datosComerciales Datos del ensayo, orden, cotización o informe
 * @param \PDO $db Conexión a base de datos PDO
 * @return array{autorizado: bool, motivo?: string, mensaje?: string, saldo?: float}
 */
function verificarAutorizacionPagoEnvio(array $datosComerciales, \PDO $db): array {
    // Normalizar condición comercial
    $cond = mb_strtolower(trim((string)($datosComerciales['condicion_comercial'] ?? $datosComerciales['condicion_pago'] ?? $datosComerciales['forma_pago'] ?? 'contado')), 'UTF-8');

    // Si es Crédito ($cond === 'credito' o contiene 'crédito' o 'credito'):
    if ($cond === 'credito' || strpos($cond, 'crédito') !== false || strpos($cond, 'credito') !== false) {
        return [
            'autorizado' => true,
            'motivo' => 'Crédito autoriza despacho'
        ];
    }

    // Si es de pago inmediato / Contado ('contado', 'contra_entrega', 'pago contra entrega', 'inmediato', etc.):
    $codigo = trim((string)($datosComerciales['cot_codigo'] ?? $datosComerciales['codigo_cotizacion'] ?? $datosComerciales['codigo'] ?? $datosComerciales['factura_numero'] ?? ''));
    if ($codigo === '') {
        return ['autorizado' => true];
    }

    $codLimpio = preg_replace('/^FAC-/', '', $codigo);
    $candidatos = array_values(array_unique([
        'FAC-' . $codigo,
        $codigo,
        'FAC-' . $codLimpio,
        $codLimpio
    ]));

    $placeholders = implode(',', array_fill(0, count($candidatos), '?'));
    $stmtCxC = $db->prepare("SELECT estado, saldo FROM cuentas_por_cobrar WHERE factura_numero IN ($placeholders) LIMIT 1");
    $stmtCxC->execute($candidatos);
    $cxc = $stmtCxC->fetch(\PDO::FETCH_ASSOC);

    if ($cxc && ($cxc['estado'] !== 'Pagado' || (float)$cxc['saldo'] > 0.01)) {
        return [
            'autorizado' => false,
            'mensaje' => 'El cliente no ha pagado; no se pueden enviar resultados',
            'saldo' => (float)$cxc['saldo']
        ];
    }

    // Si no existe registro de CxC o está 'Pagado' con saldo <= 0.01:
    return ['autorizado' => true];
}

/**
 * Extrae los datos técnicos de una muestra desde las filas guardadas en la matriz técnica (resultados_json).
 * La matriz actúa como fuente de verdad para Edad (días), Fecha de Ensayo, Fecha de Fabricación,
 * Temperatura (°C), Área Transversal (in² / cm²), Tamaño de Cilindro, Diámetros, Longitudes, Masa y Carga.
 */
function obtenerDatosMuestraDesdeMatriz(array $filasMatriz, string $codigoMuestra, array $capturaTecnica = []): array {
    $codigoBuscado = strtoupper(trim($codigoMuestra));
    $resultado = [
        'encontrada' => false,
        'codigo_muestra' => $codigoMuestra,
        'edad_dias' => null,
        'fecha_fabricacion' => null,
        'fecha_ensayo' => null,
        'fecha_ensayo_hora' => null,
        'fecha_rotura_programada' => null,
        'tamano_cilindro' => null,
        'temperatura_c' => null,
        'area' => null,
        'unidad_area' => 'in2',
        'diametro_1' => null,
        'diametro_2' => null,
        'largo_1' => null,
        'largo_2' => null,
        'masa_kg' => null,
        'peso_volumetrico' => null,
        'carga' => null,
        'resistencia_psi' => null,
        'resistencia_kgcm2' => null,
        'tipo_falla' => null,
        'es_replica' => false,
        'muestra_origen' => null,
        'fila_cruda' => []
    ];

    if ($codigoBuscado === '' || (empty($filasMatriz) && empty($capturaTecnica))) {
        return $resultado;
    }

    $codigoBuscadoBase = normalizarCodigoMuestraBasePHP($codigoBuscado);
    $buscadoEsCr = str_ends_with($codigoBuscado, '-CR');
    $filaEncontrada = null;
    foreach ($filasMatriz as $fila) {
        if (!is_array($fila)) continue;
        $colCod = obtenerColumnaCodigoMuestra($fila);
        $codFila = $colCod !== null ? strtoupper(trim((string)($fila[$colCod] ?? ''))) : '';
        if ($codFila === '' && isset($fila['codigo_muestra'])) {
            $codFila = strtoupper(trim((string)$fila['codigo_muestra']));
        }
        if ($codFila === '' && isset($fila['codigo_lab'])) {
            $codFila = strtoupper(trim((string)$fila['codigo_lab']));
        }
        if ($codFila === $codigoBuscado) {
            $filaEncontrada = $fila;
            break;
        }
        if ($codFila !== '' && $buscadoEsCr === str_ends_with($codFila, '-CR') && normalizarCodigoMuestraBasePHP($codFila) === $codigoBuscadoBase) {
            $filaEncontrada = $fila;
            break;
        }
    }

    $filaTecnicaEncontrada = null;
    foreach ($capturaTecnica as $ft) {
        if (!is_array($ft)) continue;
        $codFt = strtoupper(trim((string)($ft['codigo_lab'] ?? ($ft['codigo_muestra'] ?? ''))));
        if ($codFt === $codigoBuscado) {
            $filaTecnicaEncontrada = $ft;
            break;
        }
    }

    if (!$filaEncontrada && !$filaTecnicaEncontrada) {
        return $resultado;
    }

    $resultado['encontrada'] = true;
    $resultado['fila_cruda'] = $filaEncontrada ?: ($filaTecnicaEncontrada ?: []);
    $resultado['es_replica'] = $filaEncontrada ? esFilaReplicaMatriz($filaEncontrada) : str_ends_with($codigoBuscado, '-CR');
    $resultado['muestra_origen'] = $filaEncontrada['_muestra_origen'] ?? null;

    $fechaFabricacionStr = null;
    $fechaRupturaStr = null;

    foreach (($filaEncontrada ?: []) as $k => $v) {
        if ($v === null || $v === '' || str_starts_with((string)$k, '_')) {
            continue;
        }
        $kNorm = mb_strtolower(trim((string)$k), 'UTF-8');
        $kClean = preg_replace('/[^a-z0-9]/u', '', strtr($kNorm, ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','²'=>'2']));

        // Capturar fechas textuales de fabricación y ruptura si existen
        if (in_array($kClean, ['fechadefabricacion', 'fechafabricacion', 'fechademoldeo', 'fechamoldeo', 'fechamuestreo', 'fmoldeo', 'ffabricacion'], true) || (str_contains($kClean, 'fecha') && (str_contains($kClean, 'moldeo') || str_contains($kClean, 'fabricacion')))) {
            $fechaFabricacionStr = trim((string)$v);
        } elseif (in_array($kClean, ['fechaderuptura', 'fecharuptura', 'fechadeensayo', 'fechaensayo', 'fecharotura', 'fechaderotura', 'frotura', 'fensayo'], true) || (str_contains($kClean, 'fecha') && (str_contains($kClean, 'ruptura') || str_contains($kClean, 'ensayo') || str_contains($kClean, 'rotura')))) {
            $fechaRupturaStr = trim((string)$v);
        }

        $valStr = str_replace(',', '.', trim((string)$v));
        $valNum = is_numeric($valStr) ? (float)$valStr : null;

        if ($valNum === null) continue;

        if (in_array($kClean, ['edaddias', 'edad', 'dias', 'diasrotura', 'edadrotura'], true) || str_contains($kNorm, 'edad')) {
            if ($valNum > 0) $resultado['edad_dias'] = (int)round($valNum);
        } elseif (in_array($kClean, ['tempc', 'temperaturac', 'temperatura', 'temp'], true) || str_contains($kNorm, 'temp')) {
            $resultado['temperatura_c'] = $valNum;
        } elseif (in_array($kClean, ['areain2', 'areacm2', 'areain', 'areacm', 'area', 'areatransversal'], true) || str_contains($kClean, 'area')) {
            if ($valNum > 0) {
                $resultado['area'] = $valNum;
                if (str_contains($kClean, 'cm')) {
                    $resultado['unidad_area'] = 'cm2';
                }
            }
        } elseif (in_array($kClean, ['diametro1cm', 'diametro1in', 'diametro1', 'd1', 'diametrocm', 'diametro'], true)) {
            if ($valNum > 0) $resultado['diametro_1'] = $valNum;
        } elseif (in_array($kClean, ['diametro2cm', 'diametro2in', 'diametro2', 'd2'], true)) {
            if ($valNum > 0) $resultado['diametro_2'] = $valNum;
        } elseif (in_array($kClean, ['longitud1cm', 'largo1cm', 'longitud1', 'largo1', 'l1', 'alturacm', 'altura'], true)) {
            if ($valNum > 0) $resultado['largo_1'] = $valNum;
        } elseif (in_array($kClean, ['longitud2cm', 'largo2cm', 'longitud2', 'largo2', 'l2'], true)) {
            if ($valNum > 0) $resultado['largo_2'] = $valNum;
        } elseif (in_array($kClean, ['masakg', 'pesokg', 'masa', 'masag'], true)) {
            if ($valNum > 0) $resultado['masa_kg'] = $valNum;
        } elseif (str_contains($kClean, 'pesovolum') || in_array($kClean, ['pvkgm3', 'pv'], true)) {
            if ($valNum > 0) $resultado['peso_volumetrico'] = $valNum;
        } elseif (in_array($kClean, ['cargalb', 'cargakg', 'carga', 'cargamaxima', 'lecturacargalbf'], true) || str_starts_with($kClean, 'carga')) {
            if ($valNum > 0) $resultado['carga'] = $valNum;
        } elseif (str_contains($kClean, 'compresion') && (str_contains($kClean, 'lbin') || str_contains($kClean, 'psi'))) {
            if ($valNum > 0) $resultado['resistencia_psi'] = $valNum;
        } elseif (str_contains($kClean, 'compresion') && str_contains($kClean, 'kgcm')) {
            if ($valNum > 0) $resultado['resistencia_kgcm2'] = $valNum;
        }
    }

    // Fusionar mediciones crudas y resultados calculados desde captura_tecnica (Hoja Técnica RT-FM-61/57/36/63/38)
    if (is_array($filaTecnicaEncontrada)) {
        $leerNumFt = static function (array $row, array $claves): ?float {
            foreach ($claves as $ck) {
                if (isset($row[$ck]) && trim((string)$row[$ck]) !== '') {
                    $v = str_replace(',', '.', trim((string)$row[$ck]));
                    if (is_numeric($v) && (float)$v > 0) {
                        return (float)$v;
                    }
                }
            }
            return null;
        };
        if (($v = $leerNumFt($filaTecnicaEncontrada, ['diametro_1', 'd1'])) !== null) $resultado['diametro_1'] = $v;
        if (($v = $leerNumFt($filaTecnicaEncontrada, ['diametro_2', 'd2'])) !== null) $resultado['diametro_2'] = $v;
        if (($v = $leerNumFt($filaTecnicaEncontrada, ['largo_1', 'l1', 'largo_cm'])) !== null) $resultado['largo_1'] = $v;
        if (($v = $leerNumFt($filaTecnicaEncontrada, ['largo_2', 'l2', 'alto_cm'])) !== null) $resultado['largo_2'] = $v;
        if (($v = $leerNumFt($filaTecnicaEncontrada, ['masa_kg', 'masa_recibida_kg'])) !== null) $resultado['masa_kg'] = $v;
        if (($v = $leerNumFt($filaTecnicaEncontrada, ['carga_lb', 'carga'])) !== null) $resultado['carga'] = $v;
        if (($v = $leerNumFt($filaTecnicaEncontrada, ['area_in2', 'area_neta_in2', 'area_bruta_in2'])) !== null) {
            $resultado['area'] = $v;
            $resultado['unidad_area'] = 'in2';
        } elseif (($v = $leerNumFt($filaTecnicaEncontrada, ['area_cm2'])) !== null && $resultado['area'] === null) {
            $resultado['area'] = $v;
            $resultado['unidad_area'] = 'cm2';
        }
        if (($v = $leerNumFt($filaTecnicaEncontrada, ['peso_volumetrico'])) !== null) $resultado['peso_volumetrico'] = $v;
        if (($v = $leerNumFt($filaTecnicaEncontrada, ['esfuerzo_psi'])) !== null) $resultado['resistencia_psi'] = $v;
        if (($v = $leerNumFt($filaTecnicaEncontrada, ['esfuerzo_kgcm2', 'mr_kgcm2'])) !== null) $resultado['resistencia_kgcm2'] = $v;
        if (!empty($filaTecnicaEncontrada['tipo_falla'])) {
            $resultado['tipo_falla'] = trim((string)$filaTecnicaEncontrada['tipo_falla']);
        }
        if (!empty($filaTecnicaEncontrada['fecha_ensayo'])) {
            $fEnsFt = trim((string)$filaTecnicaEncontrada['fecha_ensayo']);
            if ($fEnsFt !== '') {
                $resultado['fecha_ensayo_hora'] = $fEnsFt;
                if (!$fechaRupturaStr) {
                    $fechaRupturaStr = $fEnsFt;
                }
            }
        }
    }

    if ($fechaFabricacionStr) {
        $tFab = strtotime($fechaFabricacionStr);
        if ($tFab !== false) {
            $resultado['fecha_fabricacion'] = date('Y-m-d', $tFab);
        } else {
            $resultado['fecha_fabricacion'] = $fechaFabricacionStr;
        }
    }
    if ($fechaRupturaStr) {
        if ($resultado['fecha_ensayo_hora'] === null && str_contains($fechaRupturaStr, ':')) {
            $resultado['fecha_ensayo_hora'] = $fechaRupturaStr;
        }
        $tRup = strtotime($fechaRupturaStr);
        if ($tRup !== false) {
            $resultado['fecha_ensayo'] = date('Y-m-d', $tRup);
        } else {
            $resultado['fecha_ensayo'] = $fechaRupturaStr;
        }
    }

    // Si no hubo edad explícita numérica pero hay fecha de fabricación y ruptura, calcular días
    if ($resultado['edad_dias'] === null && !empty($resultado['fecha_fabricacion']) && !empty($resultado['fecha_ensayo'])) {
        $tFab = strtotime($resultado['fecha_fabricacion']);
        $tRup = strtotime($resultado['fecha_ensayo']);
        if ($tFab !== false && $tRup !== false && $tRup >= $tFab) {
            $diffDias = (int)round(($tRup - $tFab) / 86400);
            if ($diffDias > 0) {
                $resultado['edad_dias'] = $diffDias;
            }
        }
    }

    // Determinar la fecha programada de rotura
    if (!empty($resultado['fecha_ensayo'])) {
        $resultado['fecha_rotura_programada'] = $resultado['fecha_ensayo'];
    } elseif (!empty($resultado['fecha_fabricacion']) && $resultado['edad_dias'] !== null && $resultado['edad_dias'] > 0) {
        $tFab = strtotime($resultado['fecha_fabricacion']);
        if ($tFab !== false) {
            $resultado['fecha_rotura_programada'] = date('Y-m-d', strtotime("+{$resultado['edad_dias']} days", $tFab));
        }
    }

    // Detección de tamaño de probeta / cilindro (sin inyectar áreas nominales ficticias)
    $diam = $resultado['diametro_1'] ?? ($resultado['diametro_2'] ?? null);
    $filaStr = json_encode($filaEncontrada ?: []);
    if (preg_match('/4\s*[xX*]\s*8|10\s*[xX*]\s*20/', $filaStr) || ($diam !== null && (($diam >= 9.0 && $diam <= 11.5) || ($diam >= 3.5 && $diam <= 4.5)))) {
        $resultado['tamano_cilindro'] = '4x8 in (10x20 cm)';
    } elseif (preg_match('/6\s*[xX*]\s*12|15\s*[xX*]\s*30/', $filaStr) || ($diam !== null && (($diam >= 14.0 && $diam <= 16.5) || ($diam >= 5.5 && $diam <= 6.5)))) {
        $resultado['tamano_cilindro'] = '6x12 in (15x30 cm)';
    }

    return $resultado;
}

/**
 * Crea o actualiza exactamente 1 espécimen para la muestra/réplica y su plan de roturas
 * según los datos individuales de la fila de matriz técnica.
 * Cero sufijos -C1..Cn. Código de probeta = código de muestra.
 */
function sincronizarEspecimenYPlanFila(PDO $db, int $muestraId, string $codigoLab, array $datosMat): void {
    if ($muestraId <= 0 || empty($codigoLab)) {
        return;
    }

    $codigoLimpio = trim($codigoLab);
    $edadDias = $datosMat['edad_dias'] ?? null;
    $fechaProg = $datosMat['fecha_rotura_programada'] ?? null;
    $fechaMoldeo = $datosMat['fecha_fabricacion'] ?? null;
    $dimensiones = $datosMat['tamano_cilindro'] ?? '15 x 30 cm';

    if (!$fechaMoldeo) {
        $stmtLm = $db->prepare("SELECT fecha_moldeo FROM lotes_muestras WHERE id_recepcion = :id LIMIT 1");
        $stmtLm->execute(['id' => $muestraId]);
        $fechaMoldeo = $stmtLm->fetchColumn() ?: date('Y-m-d');
    }

    // 1. Buscar si ya existe espécimen para esta muestra
    $stmtEsp = $db->prepare("SELECT id, codigo_lab, estado FROM especimenes WHERE muestra_id = :mid ORDER BY id ASC LIMIT 1");
    $stmtEsp->execute(['mid' => $muestraId]);
    $espExistente = $stmtEsp->fetch(PDO::FETCH_ASSOC);

    $nuevoEstadoEsp = ($edadDias !== null && $edadDias > 0) ? 'programado' : 'en_curado';

    if ($espExistente) {
        $espId = (int)$espExistente['id'];
        $estadoActual = $espExistente['estado'];
        if ($estadoActual !== 'ensayado') {
            $stmtUpdEsp = $db->prepare("
                UPDATE especimenes 
                SET codigo_lab = :cod, dimensiones = :dim, fecha_moldeo = :fm, estado = :est 
                WHERE id = :id
            ");
            $stmtUpdEsp->execute([
                'cod' => $codigoLimpio,
                'dim' => $dimensiones,
                'fm' => $fechaMoldeo,
                'est' => $nuevoEstadoEsp,
                'id' => $espId
            ]);
        }
    } else {
        $stmtCodChk = $db->prepare("SELECT id FROM especimenes WHERE codigo_lab = :cod LIMIT 1");
        $stmtCodChk->execute(['cod' => $codigoLimpio]);
        $idCodExistente = (int)$stmtCodChk->fetchColumn();

        if ($idCodExistente > 0) {
            $espId = $idCodExistente;
            $db->prepare("UPDATE especimenes SET muestra_id = :mid WHERE id = :id")->execute(['mid' => $muestraId, 'id' => $espId]);
        } else {
            $stmtInsEsp = $db->prepare("
                INSERT INTO especimenes (muestra_id, codigo_lab, tipo, dimensiones, fecha_moldeo, estado)
                VALUES (:mid, :cod, 'cilindro_concreto', :dim, :fm, :est)
            ");
            $stmtInsEsp->execute([
                'mid' => $muestraId,
                'cod' => $codigoLimpio,
                'dim' => $dimensiones,
                'fm' => $fechaMoldeo,
                'est' => $nuevoEstadoEsp
            ]);
            $espId = (int)$db->lastInsertId();
        }
    }

    // 2. Asegurar registro base en planes_rotura (para trazabilidad de estado activo/cerrado)
    //    y sincronizar plan_rotura_edades únicamente si hay edad/fecha programada real.
    $stmtPlanBase = $db->prepare("SELECT id, estado FROM planes_rotura WHERE muestra_id = :mid ORDER BY id DESC LIMIT 1");
    $stmtPlanBase->execute(['mid' => $muestraId]);
    $planBase = $stmtPlanBase->fetch(PDO::FETCH_ASSOC);
    if (!$planBase) {
        try {
            $db->prepare("INSERT INTO planes_rotura (muestra_id, estado, creado_por) VALUES (:mid, 'activo', 1)")
               ->execute(['mid' => $muestraId]);
            $planBase = ['id' => (int)$db->lastInsertId(), 'estado' => 'activo'];
        } catch (\Throwable $e) {
            $planBase = false;
        }
    }

    if ($edadDias !== null && $edadDias > 0 && !empty($fechaProg)) {
        $toleranciaHoras = class_exists(\Cycsa\Modulos\Operaciones\Servicios\ConfigCalculoLabServicio::class)
            ? \Cycsa\Modulos\Operaciones\Servicios\ConfigCalculoLabServicio::obtenerToleranciaHorasAstmC39((int)$edadDias)
            : 20.0;

        $plan = $planBase;

        if ($plan) {
            $planId = (int)$plan['id'];
            $stmtRot = $db->prepare("
                SELECT COUNT(*) FROM roturas rot 
                JOIN plan_rotura_edades pre ON rot.plan_edad_id = pre.id 
                WHERE pre.plan_rotura_id = :pid
            ");
            $stmtRot->execute(['pid' => $planId]);
            $hayRoturas = ((int)$stmtRot->fetchColumn() > 0);

            if (!$hayRoturas) {
                $stmtEd = $db->prepare("SELECT id FROM plan_rotura_edades WHERE plan_rotura_id = :pid LIMIT 1");
                $stmtEd->execute(['pid' => $planId]);
                $planEdadId = (int)$stmtEd->fetchColumn();

                if ($planEdadId > 0) {
                    $db->prepare("UPDATE plan_rotura_edades SET edad_dias = :edad, fecha_programada = :fprog, tolerancia_horas = :tol, cantidad = 1, estado = 'pendiente' WHERE id = :id")
                       ->execute(['edad' => $edadDias, 'fprog' => $fechaProg, 'tol' => $toleranciaHoras, 'id' => $planEdadId]);
                } else {
                    $db->prepare("INSERT INTO plan_rotura_edades (plan_rotura_id, edad_dias, cantidad, fecha_programada, tolerancia_horas, estado) VALUES (:pid, :edad, 1, :fprog, :tol, 'pendiente')")
                       ->execute(['pid' => $planId, 'edad' => $edadDias, 'fprog' => $fechaProg, 'tol' => $toleranciaHoras]);
                    $planEdadId = (int)$db->lastInsertId();
                }
            }
        } else {
            $stmtInsPlan = $db->prepare("
                INSERT INTO planes_rotura (muestra_id, estado, creado_por)
                VALUES (:mid, 'activo', 1)
            ");
            $stmtInsPlan->execute(['mid' => $muestraId]);
            $planId = (int)$db->lastInsertId();

            $db->prepare("INSERT INTO plan_rotura_edades (plan_rotura_id, edad_dias, cantidad, fecha_programada, tolerancia_horas, estado) VALUES (:pid, :edad, 1, :fprog, :tol, 'pendiente')")
               ->execute(['pid' => $planId, 'edad' => $edadDias, 'fprog' => $fechaProg, 'tol' => $toleranciaHoras]);
            $planEdadId = (int)$db->lastInsertId();
        }

        // 3. Vincular el espécimen único a la edad programada en plan_rotura_asignaciones
        if ($espId > 0 && !empty($planEdadId) && $planEdadId > 0) {
            $stmtChkAsig = $db->prepare("SELECT id FROM plan_rotura_asignaciones WHERE especimen_id = :espid LIMIT 1");
            $stmtChkAsig->execute(['espid' => $espId]);
            $asigId = (int)$stmtChkAsig->fetchColumn();
            if ($asigId > 0) {
                $db->prepare("UPDATE plan_rotura_asignaciones SET plan_edad_id = :peid WHERE id = :id")
                   ->execute(['peid' => $planEdadId, 'id' => $asigId]);
            } else {
                $db->prepare("INSERT INTO plan_rotura_asignaciones (plan_edad_id, especimen_id) VALUES (:peid, :espid)")
                   ->execute(['peid' => $planEdadId, 'espid' => $espId]);
            }
        }
    }

    // 4. Si en Captura Técnica / Matriz ya se registraron Carga y Área/Resistencia:
    //    - Garantizar dimensiones y plan_edad_id (en estado 'pendiente') para que en Laboratorio aparezca listo el botón "Romper".
    //    - NO marcar automáticamente como 'ensayado' ni crear rotura sin que el operador pulse "Romper" en Laboratorio.
    //    - Si el espécimen YA fue roto explícitamente en Laboratorio ($rotExistId > 0), sincronizar sus valores actualizados.
    $cargaMat = isset($datosMat['carga']) && is_numeric($datosMat['carga']) ? (float)$datosMat['carga'] : 0.0;
    $d1Mat = isset($datosMat['diametro_1']) && is_numeric($datosMat['diametro_1']) ? (float)$datosMat['diametro_1'] : 0.0;
    $d2Mat = isset($datosMat['diametro_2']) && is_numeric($datosMat['diametro_2']) ? (float)$datosMat['diametro_2'] : 0.0;
    $l1Mat = isset($datosMat['largo_1']) && is_numeric($datosMat['largo_1']) ? (float)$datosMat['largo_1'] : 0.0;
    $l2Mat = isset($datosMat['largo_2']) && is_numeric($datosMat['largo_2']) ? (float)$datosMat['largo_2'] : 0.0;
    $masaMat = isset($datosMat['masa_kg']) && is_numeric($datosMat['masa_kg']) ? (float)$datosMat['masa_kg'] : 0.0;
    $areaMat = 0.0;
    if ($d1Mat > 0 && $d2Mat > 0 && class_exists(\Cycsa\Modulos\Operaciones\Servicios\ConfigCalculoLabServicio::class)) {
        $areaMat = round(\Cycsa\Modulos\Operaciones\Servicios\ConfigCalculoLabServicio::calcularAreaCilindroIn2($d1Mat, $d2Mat), 4);
    } elseif (isset($datosMat['area']) && is_numeric($datosMat['area']) && (float)$datosMat['area'] > 0) {
        $areaMat = (float)$datosMat['area'];
        if (($datosMat['unidad_area'] ?? 'in2') === 'cm2') {
            $areaMat = round($areaMat / 6.4516, 4);
        }
    }
    $psiMat = isset($datosMat['resistencia_psi']) && is_numeric($datosMat['resistencia_psi']) ? (float)$datosMat['resistencia_psi'] : 0.0;
    $kgcm2Mat = isset($datosMat['resistencia_kgcm2']) && is_numeric($datosMat['resistencia_kgcm2']) ? (float)$datosMat['resistencia_kgcm2'] : 0.0;

    if ($espId > 0 && $cargaMat > 0 && ($areaMat > 0 || $psiMat > 0)) {
        try {
            if ($areaMat <= 0 && $psiMat > 0) {
                $areaMat = round($cargaMat / $psiMat, 4);
            }
            if ($psiMat <= 0 && $areaMat > 0 && class_exists(\Cycsa\Modulos\Operaciones\Servicios\ConfigCalculoLabServicio::class)) {
                $calcRes = \Cycsa\Modulos\Operaciones\Servicios\ConfigCalculoLabServicio::calcularResistenciaCilindro($cargaMat, $areaMat, [], $db);
                $psiMat = (float)$calcRes['esfuerzo_psi'];
                if ($kgcm2Mat <= 0) {
                    $kgcm2Mat = (float)$calcRes['esfuerzo_kgcm2'];
                }
            } elseif ($kgcm2Mat <= 0 && $psiMat > 0) {
                $divKg = class_exists(\Cycsa\Modulos\Operaciones\Servicios\ConfigCalculoLabServicio::class)
                    ? \Cycsa\Modulos\Operaciones\Servicios\ConfigCalculoLabServicio::obtenerFloat('cilindros_divisor_kgcm2', 14.2029, $db)
                    : 14.2029;
                $kgcm2Mat = round($psiMat / $divKg, 2);
            }

            // Garantizar que exista plan_edad_id (pendiente) para habilitar el botón Romper en Laboratorio
            if (empty($planEdadId) || $planEdadId <= 0) {
                $stmtAsigEx = $db->prepare("SELECT plan_edad_id FROM plan_rotura_asignaciones WHERE especimen_id = :espid LIMIT 1");
                $stmtAsigEx->execute(['espid' => $espId]);
                $planEdadId = (int)$stmtAsigEx->fetchColumn();
            }
            if (empty($planEdadId) || $planEdadId <= 0) {
                $edadSync = ($edadDias !== null && $edadDias > 0) ? (int)$edadDias : 28;
                $fProgSync = !empty($fechaProg) ? $fechaProg : (!empty($datosMat['fecha_ensayo']) ? $datosMat['fecha_ensayo'] : date('Y-m-d'));
                $tolSync = class_exists(\Cycsa\Modulos\Operaciones\Servicios\ConfigCalculoLabServicio::class)
                    ? \Cycsa\Modulos\Operaciones\Servicios\ConfigCalculoLabServicio::obtenerToleranciaHorasAstmC39($edadSync)
                    : 20.0;
                $stmtP = $db->prepare("SELECT id FROM planes_rotura WHERE muestra_id = :mid ORDER BY id DESC LIMIT 1");
                $stmtP->execute(['mid' => $muestraId]);
                $planIdSync = (int)$stmtP->fetchColumn();
                if ($planIdSync <= 0) {
                    $db->prepare("INSERT INTO planes_rotura (muestra_id, estado, creado_por) VALUES (:mid, 'activo', :usr)")
                       ->execute(['mid' => $muestraId, 'usr' => (int)($_SESSION['usuario_id'] ?? 1)]);
                    $planIdSync = (int)$db->lastInsertId();
                }
                $db->prepare("INSERT INTO plan_rotura_edades (plan_rotura_id, edad_dias, cantidad, fecha_programada, tolerancia_horas, estado) VALUES (:pid, :ed, 1, :fp, :tol, 'pendiente')")
                   ->execute(['pid' => $planIdSync, 'ed' => $edadSync, 'fp' => $fProgSync, 'tol' => $tolSync]);
                $planEdadId = (int)$db->lastInsertId();
                $db->prepare("INSERT INTO plan_rotura_asignaciones (plan_edad_id, especimen_id) VALUES (:peid, :espid)")
                   ->execute(['peid' => $planEdadId, 'espid' => $espId]);
            }

            // Actualizar dimensiones conocidas sin cambiar estado a 'ensayado'
            if (!empty($dimensiones)) {
                $db->prepare("UPDATE especimenes SET dimensiones = :dim WHERE id = :id")
                   ->execute(['dim' => $dimensiones, 'id' => $espId]);
            }

            // Solo actualizar la tabla `roturas` si el espécimen YA fue roto explícitamente en Laboratorio
            $stmtChkRot = $db->prepare("SELECT id FROM roturas WHERE especimen_id = :espid LIMIT 1");
            $stmtChkRot->execute(['espid' => $espId]);
            $rotExistId = (int)$stmtChkRot->fetchColumn();

            if ($rotExistId > 0) {
                $fechaRealRaw = trim((string)($datosMat['fecha_ensayo_hora'] ?? ($datosMat['fecha_ensayo'] ?? '')));
                if ($fechaRealRaw !== '') {
                    $fechaRealRaw = str_replace('T', ' ', $fechaRealRaw);
                    $tsReal = strtotime($fechaRealRaw);
                    $fechaRealSql = $tsReal !== false
                        ? (str_contains($fechaRealRaw, ':') ? date('Y-m-d H:i:s', $tsReal) : date('Y-m-d', $tsReal) . ' 08:00:00')
                        : date('Y-m-d H:i:s');
                } else {
                    $fechaRealSql = date('Y-m-d H:i:s');
                }

                $edadCalcSync = ($edadDias !== null && $edadDias > 0) ? (int)$edadDias : null;
                if ($edadCalcSync === null && !empty($fechaMoldeo)) {
                    $tM = strtotime(substr((string)$fechaMoldeo, 0, 10));
                    $tE = strtotime(substr($fechaRealSql, 0, 10));
                    if ($tM !== false && $tE !== false && $tE >= $tM) {
                        $edadCalcSync = (int)round(($tE - $tM) / 86400);
                    }
                }

                $pvMat = isset($datosMat['peso_volumetrico']) && is_numeric($datosMat['peso_volumetrico']) && (float)$datosMat['peso_volumetrico'] > 0
                    ? (float)$datosMat['peso_volumetrico']
                    : null;
                if ($pvMat === null && $masaMat > 0 && $areaMat > 0 && ($l1Mat > 0 || $l2Mat > 0) && class_exists(\Cycsa\Modulos\Operaciones\Servicios\ConfigCalculoLabServicio::class)) {
                    $lPromM = ($l1Mat > 0 && $l2Mat > 0) ? (($l1Mat + $l2Mat) / 2.0) : ($l1Mat > 0 ? $l1Mat : $l2Mat);
                    $pvMat = \Cycsa\Modulos\Operaciones\Servicios\ConfigCalculoLabServicio::calcularPesoVolumetricoKgM3($masaMat, $areaMat, $lPromM, null, $db);
                }

                $tipoFallaSync = !empty($datosMat['tipo_falla']) ? substr(trim((string)$datosMat['tipo_falla']), 0, 50) : 'Tipo 1 (Cono bien formado)';
                $crudosArr = array_filter([
                    'diametro_1' => $d1Mat > 0 ? (string)$d1Mat : null,
                    'diametro_2' => $d2Mat > 0 ? (string)$d2Mat : null,
                    'largo_1' => $l1Mat > 0 ? (string)$l1Mat : null,
                    'largo_2' => $l2Mat > 0 ? (string)$l2Mat : null,
                    'masa_kg' => $masaMat > 0 ? (string)$masaMat : null,
                    'origen' => 'matriz_captura_tecnica',
                ], static fn($v) => $v !== null);
                $crudosJson = json_encode($crudosArr, JSON_UNESCAPED_UNICODE);

                $db->prepare("
                    UPDATE roturas
                    SET plan_edad_id = :peid, fecha_real = :fr, edad_calculada = :ec, carga = :c, area = :a,
                        peso_volumetrico = :pv, esfuerzo_psi = :psi, esfuerzo_kgcm2 = :kg, tipo_falla = :tf,
                        datos_crudos = :dc
                    WHERE id = :id
                ")->execute([
                    'peid' => $planEdadId, 'fr' => $fechaRealSql, 'ec' => $edadCalcSync,
                    'c' => $cargaMat, 'a' => $areaMat, 'pv' => $pvMat,
                    'psi' => $psiMat, 'kg' => $kgcm2Mat, 'tf' => $tipoFallaSync,
                    'dc' => $crudosJson, 'id' => $rotExistId,
                ]);
            }
        } catch (\Throwable $e) {
            error_log('sincronizarEspecimenYPlanFila (preparar datos matriz): ' . $e->getMessage());
        }
    }
}

/**
 * Sincroniza el orden de lote y las filas de réplica CR (-CR) de la matriz técnica hacia recepcion_muestras / lotes_muestras en Laboratorio.
 * Retorna la cantidad de réplicas nuevas insertadas en recepcion_muestras.
 */
function sincronizarReplicasMatrizConLab(PDO $db, int $idOs, int $idHoja, int $idDetalle, array $filasMatriz, array $capturaTecnica = []): int {
    if ($idOs <= 0 || empty($filasMatriz)) {
        return 0;
    }

    $filasNormalizadas = normalizarReplicasMatriz($filasMatriz);
    if (empty($filasNormalizadas)) {
        return 0;
    }

    if ($idHoja <= 0 && $idDetalle > 0) {
        $hojaRes = resolverHojaPorDetalle($db, $idOs, $idDetalle);
        if ($hojaRes && !empty($hojaRes['id'])) {
            $idHoja = (int)$hojaRes['id'];
        }
    }

    $replicasCreadas = 0;
    $ordenActual = 1;

    foreach ($filasNormalizadas as $fila) {
        if (!is_array($fila)) continue;
        $colCod = obtenerColumnaCodigoMuestra($fila);
        $codigo = $colCod !== null ? trim((string)($fila[$colCod] ?? '')) : '';
        if ($codigo === '' && isset($fila['codigo_muestra'])) {
            $codigo = trim((string)$fila['codigo_muestra']);
        }
        if ($codigo === '') continue;

        $esReplica = esFilaReplicaMatriz($fila);
        $datosMat = obtenerDatosMuestraDesdeMatriz($filasNormalizadas, $codigo, $capturaTecnica);
        $tempMat = $datosMat['temperatura_c'] ?? null;
        $fechaMoldeoMat = $datosMat['fecha_fabricacion'] ?? null;

        if (!$esReplica) {
            $stmtCheck = $db->prepare("SELECT id FROM recepcion_muestras WHERE id_os = :os AND (codigo_muestra = :cod OR codigo_campo = :cod2) " . ($idHoja > 0 ? "AND (id_hoja = :hoja OR id_hoja IS NULL)" : "") . " ORDER BY id ASC LIMIT 1");
            $paramsCheck = ['os' => $idOs, 'cod' => $codigo, 'cod2' => $codigo];
            if ($idHoja > 0) $paramsCheck['hoja'] = $idHoja;
            $stmtCheck->execute($paramsCheck);
            $recId = (int)$stmtCheck->fetchColumn();

            if ($recId > 0) {
                $db->prepare("UPDATE recepcion_muestras SET orden_en_lote = :ord " . ($idHoja > 0 ? ", id_hoja = :hoja" : "") . " WHERE id = :id")
                   ->execute(array_merge(['ord' => $ordenActual, 'id' => $recId], $idHoja > 0 ? ['hoja' => $idHoja] : []));

                if ($tempMat !== null) {
                    $db->prepare("UPDATE lotes_muestras SET temperatura_c = :temp WHERE id_recepcion = :id")
                       ->execute(['temp' => (float)$tempMat, 'id' => $recId]);
                }
                if ($fechaMoldeoMat !== null) {
                    $db->prepare("UPDATE lotes_muestras SET fecha_moldeo = :fm WHERE id_recepcion = :id AND (fecha_moldeo IS NULL OR fecha_moldeo = '0000-00-00')")
                       ->execute(['fm' => $fechaMoldeoMat, 'id' => $recId]);
                }

                sincronizarEspecimenYPlanFila($db, $recId, $codigo, $datosMat);
            }
            $ordenActual++;
            continue;
        }

        // Caso Réplica (-CR)
        $codigoOrigen = trim((string)($fila['_muestra_origen'] ?? preg_replace('/-CR$/i', '', $codigo)));
        $codigoReplica = str_ends_with(strtoupper($codigo), '-CR') ? $codigo : ($codigoOrigen . '-CR');

        $stmtCheckRep = $db->prepare("SELECT id FROM recepcion_muestras WHERE id_os = :os AND (codigo_muestra = :cod OR codigo_campo = :cod2) LIMIT 1");
        $stmtCheckRep->execute(['os' => $idOs, 'cod' => $codigoReplica, 'cod2' => $codigoReplica]);
        $idRecReplica = (int)$stmtCheckRep->fetchColumn();

        if ($idRecReplica > 0) {
            $db->prepare("UPDATE recepcion_muestras SET orden_en_lote = :ord, is_qa_qc = 1, replica_codigo = '-CR' " . ($idHoja > 0 ? ", id_hoja = :hoja" : "") . " WHERE id = :id")
               ->execute(array_merge(['ord' => $ordenActual, 'id' => $idRecReplica], $idHoja > 0 ? ['hoja' => $idHoja] : []));

            if ($tempMat !== null) {
                $db->prepare("UPDATE lotes_muestras SET temperatura_c = :temp WHERE id_recepcion = :id")
                   ->execute(['temp' => (float)$tempMat, 'id' => $idRecReplica]);
            }
            sincronizarEspecimenYPlanFila($db, $idRecReplica, $codigoReplica, $datosMat);
            $ordenActual++;
            continue;
        }

        // Si no existe, heredar de la muestra origen
        $sqlOrig = "SELECT * FROM recepcion_muestras WHERE id_os = :os AND (codigo_muestra = :orig OR codigo_campo = :orig2)";
        $paramsOrig = ['os' => $idOs, 'orig' => $codigoOrigen, 'orig2' => $codigoOrigen];
        if ($idHoja > 0) {
            $sqlOrig .= " AND (id_hoja = :hoja OR id_hoja IS NULL)";
            $paramsOrig['hoja'] = $idHoja;
        }
        $sqlOrig .= " ORDER BY id ASC LIMIT 1";
        $stmtOrig = $db->prepare($sqlOrig);
        $stmtOrig->execute($paramsOrig);
        $recOrigen = $stmtOrig->fetch(PDO::FETCH_ASSOC);

        if (!$recOrigen) {
            $ordenActual++;
            continue;
        }

        $stmtInsRec = $db->prepare("
            INSERT INTO recepcion_muestras (
                id_os, id_hoja, correlativo_anual, anio, tipo_muestra,
                codigo_muestra, id_cilindro, codigo_campo, is_qa_qc, replica_codigo,
                is_sealed, orden_en_lote, plantilla_id, plantilla_version_id,
                fecha_recepcion, recibido_por, entregado_por, observaciones, estado
            ) VALUES (
                :id_os, :id_hoja, :correlativo_anual, :anio, :tipo_muestra,
                :codigo_muestra, :id_cilindro, :codigo_campo, 1, '-CR',
                1, :orden_en_lote, :plantilla_id, :plantilla_version_id,
                :fecha_recepcion, :recibido_por, :entregado_por, :observaciones, :estado
            )
        ");
        $stmtInsRec->execute([
            'id_os' => (int)$recOrigen['id_os'],
            'id_hoja' => $recOrigen['id_hoja'] ?: ($idHoja > 0 ? $idHoja : null),
            'correlativo_anual' => (int)$recOrigen['correlativo_anual'],
            'anio' => (int)$recOrigen['anio'],
            'tipo_muestra' => $recOrigen['tipo_muestra'],
            'codigo_muestra' => $codigoReplica,
            'id_cilindro' => $codigoReplica,
            'codigo_campo' => $codigoReplica,
            'orden_en_lote' => $ordenActual,
            'plantilla_id' => $recOrigen['plantilla_id'] ?? null,
            'plantilla_version_id' => $recOrigen['plantilla_version_id'] ?? null,
            'fecha_recepcion' => $recOrigen['fecha_recepcion'],
            'recibido_por' => (int)$recOrigen['recibido_por'],
            'entregado_por' => $recOrigen['entregado_por'],
            'observaciones' => 'Réplica de Control de Calidad (-CR) sincronizada desde Matriz Técnica',
            'estado' => $recOrigen['estado'] ?: 'Registrado'
        ]);
        $idNuevaRecReplica = (int)$db->lastInsertId();

        $stmtLoteOrig = $db->prepare("SELECT * FROM lotes_muestras WHERE id_recepcion = :id_rec LIMIT 1");
        $stmtLoteOrig->execute(['id_rec' => (int)$recOrigen['id']]);
        $loteOrigen = $stmtLoteOrig->fetch(PDO::FETCH_ASSOC);

        $tempReplica = $tempMat !== null ? (float)$tempMat : ($loteOrigen['temperatura_c'] ?? null);
        $fechaMoldeoRep = $fechaMoldeoMat ?: ($loteOrigen['fecha_moldeo'] ?? date('Y-m-d'));

        $stmtInsLote = $db->prepare("
            INSERT INTO lotes_muestras (
                id_recepcion, nombre_lote, diseno_resistencia, fecha_moldeo,
                revenimiento_in, revenimiento_cm, temperatura_c, procedimiento_muestreo
            ) VALUES (
                :id_rec, :nom, :dis, :f_moldeo,
                :rev_in, :rev_cm, :temp_c, :proc
            )
        ");
        $stmtInsLote->execute([
            'id_rec' => $idNuevaRecReplica,
            'nom' => ($loteOrigen['nombre_lote'] ?? 'Muestra') . ' (Réplica CR)',
            'dis' => $loteOrigen['diseno_resistencia'] ?? '',
            'f_moldeo' => $fechaMoldeoRep,
            'rev_in' => $loteOrigen['revenimiento_in'] ?? null,
            'rev_cm' => $loteOrigen['revenimiento_cm'] ?? null,
            'temp_c' => $tempReplica,
            'proc' => $loteOrigen['procedimiento_muestreo'] ?? 'ASTM / ISO 17025'
        ]);

        sincronizarEspecimenYPlanFila($db, $idNuevaRecReplica, $codigoReplica, $datosMat);

        $replicasCreadas++;
        $ordenActual++;
    }

    return $replicasCreadas;
}

/**
 * Sincroniza los resultados de rotura (carga, esfuerzos, fecha y edad) desde Laboratorio
 * hacia la matriz técnica (cotizacion_detalles.resultados_json).
 */
function sincronizarRoturasConMatriz(PDO $db, int $idHoja, int $idDetalle, array $roturasEjecutadas): int {
    if ($idDetalle <= 0 && $idHoja > 0) {
        $stmtHoja = $db->prepare("SELECT id_detalle_cotizacion FROM hojas_solicitud WHERE id = :id");
        $stmtHoja->execute(['id' => $idHoja]);
        $idDetalle = (int)$stmtHoja->fetchColumn();
    }
    $codMuestraRef = trim((string)($roturasEjecutadas[0]['codigo_lab'] ?? ''));
    if (($idHoja <= 0 || $codMuestraRef === '') && !empty($roturasEjecutadas[0]['muestra_id'])) {
        $stmtRm = $db->prepare("SELECT id_hoja, codigo_muestra FROM recepcion_muestras WHERE id = :id");
        $stmtRm->execute(['id' => (int)$roturasEjecutadas[0]['muestra_id']]);
        $rmR = $stmtRm->fetch(PDO::FETCH_ASSOC);
        if ($rmR) {
            if ($idHoja <= 0) $idHoja = (int)($rmR['id_hoja'] ?? 0);
            if ($codMuestraRef === '') $codMuestraRef = trim((string)($rmR['codigo_muestra'] ?? ''));
        }
    }
    if ($idDetalle <= 0 && $idHoja > 0) {
        try {
            if ($codMuestraRef !== '') {
                $codBaseRef = preg_replace('/-\d+$/', '', $codMuestraRef);
                $stmtHsdRef = $db->prepare("
                    SELECT id_detalle_cotizacion
                    FROM hojas_solicitud_detalles
                    WHERE id_hoja_solicitud = :hid
                      AND (codigo_muestra = :cod OR codigo_muestra = :cod_base)
                      AND id_detalle_cotizacion IS NOT NULL AND id_detalle_cotizacion > 0
                    ORDER BY orden ASC, id ASC LIMIT 1
                ");
                $stmtHsdRef->execute(['hid' => $idHoja, 'cod' => $codMuestraRef, 'cod_base' => $codBaseRef]);
                $idDetalle = (int)$stmtHsdRef->fetchColumn();
            }
            if ($idDetalle <= 0) {
                $stmtHsdFirst = $db->prepare("
                    SELECT id_detalle_cotizacion
                    FROM hojas_solicitud_detalles
                    WHERE id_hoja_solicitud = :hid
                      AND id_detalle_cotizacion IS NOT NULL AND id_detalle_cotizacion > 0
                    ORDER BY orden ASC, id ASC LIMIT 1
                ");
                $stmtHsdFirst->execute(['hid' => $idHoja]);
                $idDetalle = (int)$stmtHsdFirst->fetchColumn();
            }
        } catch (\Throwable $e) {
        }
    }
    if ($idDetalle <= 0) {
        return 0;
    }

    $stmtCd = $db->prepare("SELECT resultados_json FROM cotizacion_detalles WHERE id = :id");
    $stmtCd->execute(['id' => $idDetalle]);
    $rawJsonCd = $stmtCd->fetchColumn();
    $rawJson = function_exists('obtenerResultadosJsonMatriz')
        ? obtenerResultadosJsonMatriz($db, $idDetalle, $idHoja, is_string($rawJsonCd) ? $rawJsonCd : null)
        : (is_string($rawJsonCd) ? $rawJsonCd : null);
    if (empty($rawJson)) {
        return 0;
    }
    $matrizData = json_decode((string)$rawJson, true);
    if (!is_array($matrizData) || empty($matrizData['filas']) || !is_array($matrizData['filas'])) {
        return 0;
    }

    $filas = $matrizData['filas'];
    $actualizadas = 0;

    foreach ($roturasEjecutadas as $rot) {
        $codLab = strtoupper(trim((string)($rot['codigo_lab'] ?? '')));
        $codBase = preg_replace('/-\d+$/', '', $codLab);
        $carga = isset($rot['carga']) && $rot['carga'] !== '' ? (float)$rot['carga'] : null;
        $area = isset($rot['area']) && $rot['area'] !== '' ? (float)$rot['area'] : null;
        $pesoVol = isset($rot['peso_volumetrico']) && $rot['peso_volumetrico'] !== '' ? (float)$rot['peso_volumetrico'] : null;
        $psi = isset($rot['esfuerzo_psi']) && $rot['esfuerzo_psi'] !== '' ? (float)$rot['esfuerzo_psi'] : null;
        $kgcm2 = isset($rot['esfuerzo_kgcm2']) && $rot['esfuerzo_kgcm2'] !== '' ? (float)$rot['esfuerzo_kgcm2'] : null;
        $fechaReal = !empty($rot['fecha_real']) ? date('Y-m-d', strtotime((string)$rot['fecha_real'])) : date('Y-m-d');
        $edad = (isset($rot['edad_calculada']) && $rot['edad_calculada'] !== '' && $rot['edad_calculada'] !== null)
            ? (int)$rot['edad_calculada']
            : ((isset($rot['edad_dias']) && $rot['edad_dias'] !== '' && $rot['edad_dias'] !== null) ? (int)$rot['edad_dias'] : null);

        foreach ($filas as &$f) {
            if (!is_array($f)) continue;
            $colCod = obtenerColumnaCodigoMuestra($f);
            $codFila = $colCod !== null ? strtoupper(trim((string)($f[$colCod] ?? ''))) : '';
            if ($codFila === '' && isset($f['codigo_muestra'])) {
                $codFila = strtoupper(trim((string)$f['codigo_muestra']));
            }
            if ($codFila === '' && isset($f['codigo_lab'])) {
                $codFila = strtoupper(trim((string)$f['codigo_lab']));
            }

            if ($codFila !== '' && ($codFila === $codLab || $codFila === $codBase)) {
                $actualizoPv = false;
                $actualizoFecha = false;
                $actualizoEdad = false;
                foreach ($f as $kCol => $vCol) {
                    if (str_starts_with((string)$kCol, '_')) continue;
                    $kNorm = mb_strtolower(trim((string)$kCol), 'UTF-8');
                    $kClean = preg_replace('/[^a-z0-9]/u', '', strtr($kNorm, ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','²'=>'2','³'=>'3']));

                    if ($carga !== null && in_array($kClean, ['cargalb', 'cargakg', 'carga', 'cargamaxima', 'lecturacargalbf'], true)) {
                        $f[$kCol] = round($carga, 0);
                    } elseif ($area !== null && in_array($kClean, ['areain2', 'areacm2', 'areain', 'areacm', 'area', 'areatransversal'], true)) {
                        $f[$kCol] = round($area, 2);
                    } elseif ($pesoVol !== null && (in_array($kClean, ['pesovolumetricokgm3', 'pesovolumetrico'], true) || str_contains($kClean, 'pesovolumetrico'))) {
                        $f[$kCol] = round($pesoVol, 0);
                        $actualizoPv = true;
                    } elseif ($psi !== null && str_contains($kClean, 'compresion') && (str_contains($kClean, 'lbin') || str_contains($kClean, 'psi'))) {
                        $f[$kCol] = round($psi, 0);
                    } elseif ($kgcm2 !== null && str_contains($kClean, 'compresion') && str_contains($kClean, 'kgcm')) {
                        $f[$kCol] = round($kgcm2, 0);
                    } elseif (in_array($kClean, ['fechaderuptura', 'fecharuptura', 'fechadeensayo', 'fechaensayo', 'fecharotura', 'fechaderotura'], true) || (str_contains($kClean, 'fecha') && (str_contains($kClean, 'ruptura') || str_contains($kClean, 'ensayo') || str_contains($kClean, 'rotura')))) {
                        $f[$kCol] = $fechaReal;
                        $actualizoFecha = true;
                    } elseif ($edad !== null && in_array($kClean, ['edaddias', 'edad', 'dias', 'diasrotura', 'edadrotura'], true)) {
                        $f[$kCol] = $edad;
                        $actualizoEdad = true;
                    }
                }
                if ($pesoVol !== null && !$actualizoPv) {
                    $f['Peso Volumétrico (kg/m³)'] = round($pesoVol, 0);
                }
                if (!$actualizoFecha && !empty($rot['fecha_real'])) {
                    $f['Fecha de Ensayo'] = $fechaReal;
                }
                if ($edad !== null && !$actualizoEdad) {
                    $f['Edad (Días)'] = $edad;
                }
                $actualizadas++;
                break;
            }
        }
        unset($f);
    }

    if ($actualizadas > 0) {
        $matrizData['filas'] = $filas;
        $jsonSyncFinal = json_encode($matrizData, JSON_UNESCAPED_UNICODE);
        if (function_exists('guardarResultadosJsonMatriz')) {
            guardarResultadosJsonMatriz($db, 0, $idDetalle, $idHoja, (string)$jsonSyncFinal);
        } else {
            $db->prepare("UPDATE cotizacion_detalles SET resultados_json = :json WHERE id = :id")
               ->execute(['json' => $jsonSyncFinal, 'id' => $idDetalle]);
        }
    }

    return $actualizadas;
}

if (!function_exists('estadosOrdenServicioAprobados')) {
    /**
     * Lista canónica de estados operativos en los que una Orden de Servicio ya cuenta
     * con aprobación vigente y no debe volver a solicitar aprobación en O/S.
     *
     * @return string[]
     */
    function estadosOrdenServicioAprobados(): array {
        return [
            'Aprobada',
            'Estado 3: Aprobada',
            'Estado 3: Ingreso Directo',
            'Estado 3A: Programacion Muestreo',
            'Estado 3B: Ejecucion Muestreo',
            'Estado 3C: Espera Muestreo',
            'Estado 4: Ingreso Laboratorio',
            'En Proceso',
            'Estado 5: Solicitud Tecnicos',
            'Estado 6: Ejecucion Ensayos',
            'Estado 7: Revision Resultados',
        ];
    }
}

if (!function_exists('esTecnicoCiegoISO17025')) {
    /**
     * Indica si el usuario autenticado corresponde a un Técnico de Laboratorio (Rol 6)
     * sujeto a confidencialidad estricta ISO/IEC 17025:
     * - No puede ver cliente, razón social, dirección, proyecto ni correo.
     * - No puede imprimir, descargar PDF ni enviar informes al cliente.
     * - Solo captura sus mediciones técnicas en Operaciones y envía a revisión.
     */
    function esTecnicoCiegoISO17025(): bool {
        $rol = (int)($_SESSION['usuario_rol'] ?? 0);
        if ($rol === 6) {
            return true;
        }
        if ($rol <= 0 || in_array($rol, [1, 2, 3, 4, 5, 7], true)) {
            return false;
        }
        $permisos = $_SESSION['usuario_permisos'] ?? [];
        if (is_string($permisos)) {
            $permisos = json_decode($permisos, true) ?: [];
        }
        $tieneAprobar = is_array($permisos) && (
            !empty($permisos['operaciones']['aprobar'])
            || !empty($permisos['control_calidad']['aprobar'])
        );
        $tieneComercial = is_array($permisos) && (
            !empty($permisos['ordenes_servicio']['ver'])
            || !empty($permisos['ordenes_servicio']['crear_editar'])
            || !empty($permisos['recepcion']['ver'])
            || !empty($permisos['cotizaciones']['ver'])
        );
        return !$tieneAprobar && !$tieneComercial;
    }
}

if (!function_exists('esSupervisorOperacionesCYCSA')) {
    /**
     * Determina si el usuario tiene privilegios de Supervisión / Control de Calidad en Operaciones.
     * Nunca devuelve true para Rol 6 (Técnico de Laboratorio) aunque tenga operaciones.crear_editar.
     */
    function esSupervisorOperacionesCYCSA(): bool {
        $rol = (int)($_SESSION['usuario_rol'] ?? 0);
        if (in_array($rol, [1, 2, 3], true)) {
            return true;
        }
        if ($rol === 6) {
            return false;
        }
        $permisos = $_SESSION['usuario_permisos'] ?? [];
        if (is_string($permisos)) {
            $permisos = json_decode($permisos, true) ?: [];
        }
        return is_array($permisos) && (
            !empty($permisos['operaciones']['aprobar'])
            || !empty($permisos['control_calidad']['aprobar'])
        );
    }
}

if (!function_exists('esOrdenServicioAprobada')) {
    /**
     * Indica si el estado de una Orden de Servicio corresponde a una orden ya aprobada.
     */
    function esOrdenServicioAprobada(?string $estado): bool {
        if ($estado === null || $estado === '') {
            return false;
        }
        return in_array($estado, estadosOrdenServicioAprobados(), true);
    }
}

if (!function_exists('clasificarColumnaRecepcionOTecnico')) {
    /**
     * Clasifica una columna de matriz técnica según el responsable de captura:
     * - 'identidad': código y nombre de muestra definidos en RT-FM-13
     * - 'recepcion': datos capturados en Recepción / Órdenes de Servicio por RT-FM-13
     * - 'tecnico': mediciones y cálculos ejecutados por el técnico en Operaciones
     */
    function clasificarColumnaRecepcionOTecnico(string $nombreColumna, string $archivoFormato = ''): string {
        $norm = normalizarTextoClavePHP($nombreColumna);
        if ($norm === '') {
            return 'tecnico';
        }

        if (in_array($norm, ['codigolaboratorio', 'codigolab', 'codigomuestra'], true)) {
            return 'identidad';
        }

        if (in_array($norm, ['nombremuestra', 'nombredelamuestra'], true)) {
            return 'recepcion';
        }

        $clavesRecepcion = [
            'revenin', 'revenimientoin', 'revenimiento',
            'revencm', 'revenimientocm',
            'tempc', 'temperaturac', 'temperatura', 'temp',
            'fechadefabricacion', 'fechafabricacion', 'fechademoldeo', 'fechamoldeo', 'fechadecolado', 'fechacolado',
            'fechadeensayo', 'fechaensayo', 'fechaderuptura', 'fecharuptura', 'fechadefinalizacion', 'fechafinalizacion',
            'edaddias', 'edad',
        ];
        if (in_array($norm, $clavesRecepcion, true) || str_starts_with($norm, 'diseno')) {
            return 'recepcion';
        }

        $fmtNorm = mb_strtolower($archivoFormato, 'UTF-8');
        $esCompactacionFmt = (
            str_contains($fmtNorm, 'compactacion')
            || str_contains($fmtNorm, 'compactación')
            || str_contains($fmtNorm, 'densimetro')
            || str_contains($fmtNorm, 'densímetro')
            || str_contains($fmtNorm, 'cono_de_arena')
            || str_contains($fmtNorm, 'reemplazo_de_agua')
        );
        if ($esCompactacionFmt) {
            $clavesCompactacionRecepcion = [
                'pvsmaxkgm3', 'pvsmax', 'pvsmaximo',
                'humedadoptimapp', 'humedadoptima', 'conthumedadoptima',
                'pvssitiokgm3', 'pvssitiokgcm2', 'pvssitio',
                'pvhsitiokgm3', 'pvhsitio',
                'humedadsitiopp', 'humedadsitiokgm3', 'humedadsitio',
                'compactacionpp', 'compactacion',
                'espesorcm', 'espesor',
                'profundidadcm', 'profundidad',
                'capan', 'capa', 'capano',
                'fechademuestreo', 'fechamuestreo',
            ];
            if (
                in_array($norm, $clavesCompactacionRecepcion, true)
                || str_starts_with($norm, 'pvsmax')
                || str_starts_with($norm, 'pvssitio')
                || str_starts_with($norm, 'pvhsitio')
                || str_starts_with($norm, 'humedadoptima')
                || str_starts_with($norm, 'humedadsitio')
                || str_starts_with($norm, 'compactacion')
                || str_starts_with($norm, 'espesor')
                || str_starts_with($norm, 'profundidad')
                || str_starts_with($norm, 'capa')
                || str_starts_with($norm, 'fechademuestreo')
                || str_starts_with($norm, 'fechamuestreo')
            ) {
                return 'recepcion';
            }
        }

        return 'tecnico';
    }
}

if (!function_exists('clasificarOrigenColumnaMatriz')) {
    /**
     * Clasifica el origen exacto de cada columna de la matriz técnica según la Tabla de Sección 5:
     * - 'identidad': Código laboratorio
     * - 'recepcion': Nombre muestra, Reven. (in), Temp. (°C), Diseño..., Fecha de Fabricación, campos de recepción compactación
     * - 'calculado': Reven. (cm), Área (in²), Peso Volumétrico (kg/m³), R. Compresión (lb/in²), R. Compresión (kg/cm²), Edad (Días)
     * - 'laboratorio': Carga (lb), Fecha de Ensayo (en formatos de rotura de concreto/cilindros/mortero)
     * - 'tecnico': demás columnas técnicas
     */
    function clasificarOrigenColumnaMatriz(string $nombreColumna, string $archivoFormato = ''): string {
        $norm = normalizarTextoClavePHP($nombreColumna);
        if ($norm === '') {
            return 'tecnico';
        }

        if (in_array($norm, ['codigolaboratorio', 'codigolab', 'codigomuestra'], true)) {
            return 'identidad';
        }

        if (clasificarColumnaRecepcionOTecnico($nombreColumna, $archivoFormato) === 'recepcion') {
            return 'recepcion';
        }

        $clavesCalculadas = [
            'areain2', 'areacm2', 'areain', 'areacm', 'area',
            'pesovolumetricokgm3', 'pesovolumetrico',
            'rcompresionlbin2', 'rcompresionlbpin2', 'resistencialbin2', 'resistencialbpin2', 'rcompresionpsi', 'resistenciapsi',
            'rcompresionkgcm2', 'resistenciakgcm2', 'rcompresion', 'resistenciaalacompresion',
        ];
        if (in_array($norm, $clavesCalculadas, true)) {
            return 'calculado';
        }

        if (in_array($norm, ['cargalb', 'cargakg', 'carga', 'cargamaxima', 'cargamaximalb', 'cargamaximakg'], true)) {
            return 'laboratorio';
        }

        return 'tecnico';
    }
}

if (!function_exists('etapasFlujoOperacionesOrdenadas')) {
    /**
     * Retorna las 6 etapas canónicas del flujo unificado Recepción → Técnico → Matriz → Laboratorio → Informe.
     *
     * @return array<string, array{codigo: string, orden: int, etiqueta: string, color: string, bg: string, border: string}>
     */
    function etapasFlujoOperacionesOrdenadas(): array {
        return [
            'recepcion_borrador' => [
                'codigo' => 'recepcion_borrador',
                'orden' => 1,
                'etiqueta' => 'Recepción en borrador',
                'color' => '#475569',
                'bg' => '#f1f5f9',
                'border' => '#cbd5e1',
            ],
            'recepcion_completa' => [
                'codigo' => 'recepcion_completa',
                'orden' => 2,
                'etiqueta' => 'Recepción completa',
                'color' => '#1e40af',
                'bg' => '#dbeafe',
                'border' => '#93c5fd',
            ],
            'en_ejecucion' => [
                'codigo' => 'en_ejecucion',
                'orden' => 3,
                'etiqueta' => 'En ejecución',
                'color' => '#92400e',
                'bg' => '#fef3c7',
                'border' => '#fde68a',
            ],
            'tecnico_completo' => [
                'codigo' => 'tecnico_completo',
                'orden' => 4,
                'etiqueta' => 'Técnico completo',
                'color' => '#065f46',
                'bg' => '#d1fae5',
                'border' => '#6ee7b7',
            ],
            'matriz_en_revision' => [
                'codigo' => 'matriz_en_revision',
                'orden' => 5,
                'etiqueta' => 'Matriz en revisión',
                'color' => '#3730a3',
                'bg' => '#e0e7ff',
                'border' => '#a5b4fc',
            ],
            'informe' => [
                'codigo' => 'informe',
                'orden' => 6,
                'etiqueta' => 'Informe emitido',
                'color' => '#166534',
                'bg' => '#dcfce7',
                'border' => '#86efac',
            ],
        ];
    }
}

if (!function_exists('validarCamposObligatoriosRecepcionHoja')) {
    /**
     * Valida que cada muestra de una Hoja RT-FM-13 tenga sus campos obligatorios de recepción completos
     * antes de pasar a `recepcion_completa` e ingresar a Laboratorio.
     *
     * @param array<string, array<string, string>> $datosPorCodigo
     * @return array{completo: bool, faltantes: array<int, string>, total_muestras: int}
     */
    function validarCamposObligatoriosRecepcionHoja(PDO $db, int $idHoja, array $datosPorCodigo = []): array {
        if ($idHoja <= 0) {
            return ['completo' => false, 'faltantes' => ['Hoja RT-FM-13 inválida'], 'total_muestras' => 0];
        }

        $stmtHoja = $db->prepare("SELECT id, id_detalle_cotizacion, id_producto, muestras_json FROM hojas_solicitud WHERE id = :id LIMIT 1");
        $stmtHoja->execute(['id' => $idHoja]);
        $hoja = $stmtHoja->fetch(PDO::FETCH_ASSOC);
        if (!$hoja) {
            return ['completo' => false, 'faltantes' => ['Hoja RT-FM-13 no encontrada'], 'total_muestras' => 0];
        }

        $infoCamposDefault = obtenerCamposRecepcionParaDetalle(
            $db,
            !empty($hoja['id_detalle_cotizacion']) ? (int)$hoja['id_detalle_cotizacion'] : null,
            !empty($hoja['id_producto']) ? (int)$hoja['id_producto'] : null
        );
        $archivoMdDefault = mb_strtolower((string)($infoCamposDefault['archivo_markdown'] ?? ''), 'UTF-8');
        $cacheArchivoPorDetalle = [];
        if (!empty($hoja['id_detalle_cotizacion'])) {
            $cacheArchivoPorDetalle[(int)$hoja['id_detalle_cotizacion']] = $archivoMdDefault;
        }

        $mapaActual = construirMapaDatosRecepcionPorHoja($db, $idHoja);
        foreach ($datosPorCodigo as $codK => $valsK) {
            $kUp = strtoupper(trim((string)$codK));
            if ($kUp !== '' && is_array($valsK)) {
                $mapaActual[$kUp] = array_merge($mapaActual[$kUp] ?? [], $valsK);
            }
        }

        $muestrasLista = [];
        try {
            $stmtDet = $db->prepare("SELECT codigo_muestra, descripcion_ubicacion, datos_recepcion_json, id_detalle_cotizacion FROM hojas_solicitud_detalles WHERE id_hoja_solicitud = :hid ORDER BY orden ASC, id ASC");
            $stmtDet->execute(['hid' => $idHoja]);
            $muestrasLista = $stmtDet->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (\Throwable $e) {
            try {
                $stmtDet = $db->prepare("SELECT codigo_muestra, descripcion_ubicacion, datos_recepcion_json FROM hojas_solicitud_detalles WHERE id_hoja_solicitud = :hid ORDER BY orden ASC, id ASC");
                $stmtDet->execute(['hid' => $idHoja]);
                $muestrasLista = $stmtDet->fetchAll(PDO::FETCH_ASSOC) ?: [];
            } catch (\Throwable $e2) {
                $muestrasLista = [];
            }
        }

        if (empty($muestrasLista)) {
            $mArr = json_decode((string)($hoja['muestras_json'] ?? '[]'), true) ?: [];
            foreach ($mArr as $m) {
                $muestrasLista[] = [
                    'codigo_muestra' => (string)($m['nombre_muestra'] ?? ($m['codigo_muestra'] ?? '')),
                    'descripcion_ubicacion' => (string)($m['descripcion'] ?? ($m['nombre_muestra_cliente'] ?? '')),
                    'id_detalle_cotizacion' => !empty($m['id_detalle_cotizacion']) ? (int)$m['id_detalle_cotizacion'] : null,
                ];
            }
        }

        if (empty($muestrasLista)) {
            return [
                'completo' => false,
                'completo_parcial' => false,
                'faltantes' => ['La hoja RT-FM-13 no tiene muestras declaradas'],
                'faltantes_empezadas' => ['La hoja RT-FM-13 no tiene muestras declaradas'],
                'muestras_completas' => [],
                'muestras_en_blanco' => [],
                'total_muestras' => 0,
            ];
        }

        $faltantes = [];
        $faltantesEmpezadas = [];
        $muestrasCompletas = [];
        $muestrasEnBlanco = [];
        foreach ($muestrasLista as $mRow) {
            $cod = trim((string)($mRow['codigo_muestra'] ?? ''));
            if ($cod === '') continue;
            $codKey = strtoupper($cod);
            $datosM = $mapaActual[$codKey] ?? [];

            $idDetMuestra = !empty($mRow['id_detalle_cotizacion'])
                ? (int)$mRow['id_detalle_cotizacion']
                : (!empty($hoja['id_detalle_cotizacion']) ? (int)$hoja['id_detalle_cotizacion'] : 0);

            if ($idDetMuestra > 0) {
                if (!isset($cacheArchivoPorDetalle[$idDetMuestra])) {
                    $infoDetM = obtenerCamposRecepcionParaDetalle($db, $idDetMuestra, null);
                    $cacheArchivoPorDetalle[$idDetMuestra] = mb_strtolower((string)($infoDetM['archivo_markdown'] ?? ''), 'UTF-8');
                }
                $archivoMdMuestra = $cacheArchivoPorDetalle[$idDetMuestra];
            } else {
                $archivoMdMuestra = $archivoMdDefault;
            }
            $esConcretoMuestra = str_contains($archivoMdMuestra, 'resistencia_de_concreto') && !str_contains($archivoMdMuestra, 'compactacion');

            // Determinar si el usuario ya comenzó a llenar campos técnicos de recepción en esta fila (más allá del Nombre muestra prellenado)
            $tieneDatosTecnicosRec = false;
            if (is_array($datosM)) {
                foreach ($datosM as $kDato => $vDato) {
                    if (is_array($vDato)) continue;
                    $valTrim = trim((string)$vDato);
                    if ($valTrim === '') continue;
                    $kNorm = normalizarTextoClavePHP((string)$kDato);
                    if ($kNorm === '' || in_array($kNorm, ['nombremuestra', 'identificacion', 'ubicacion', 'codigolaboratorio', 'codigomuestra'], true)) {
                        continue;
                    }
                    $tieneDatosTecnicosRec = true;
                    break;
                }
            }

            $nomMuestra = trim((string)(buscarValorEnFilaPHP($datosM, 'Nombre muestra') ?: ($mRow['descripcion_ubicacion'] ?? '')));
            $fFab = $esConcretoMuestra ? trim((string)buscarValorEnFilaPHP($datosM, 'Fecha de Fabricación')) : '';

            $faltantesFila = [];
            if ($nomMuestra === '') {
                $faltantesFila[] = "{$cod}: Nombre muestra";
            }
            if ($esConcretoMuestra && $fFab === '') {
                $faltantesFila[] = "{$cod}: Fecha de Fabricación";
            }

            if (empty($faltantesFila)) {
                $muestrasCompletas[] = $cod;
                continue;
            }

            foreach ($faltantesFila as $ff) {
                $faltantes[] = $ff;
            }

            $esFilaEnBlanco = $esConcretoMuestra
                ? (!$tieneDatosTecnicosRec && $fFab === '')
                : (!$tieneDatosTecnicosRec && $nomMuestra === '');

            if ($esFilaEnBlanco) {
                $muestrasEnBlanco[] = $cod;
            } else {
                foreach ($faltantesFila as $ff) {
                    $faltantesEmpezadas[] = $ff;
                }
            }
        }

        return [
            'completo' => empty($faltantes),
            'completo_parcial' => !empty($muestrasCompletas) && empty($faltantesEmpezadas),
            'faltantes' => $faltantes,
            'faltantes_empezadas' => $faltantesEmpezadas,
            'muestras_completas' => $muestrasCompletas,
            'muestras_en_blanco' => $muestrasEnBlanco,
            'total_muestras' => count($muestrasLista),
        ];
    }
}

if (!function_exists('construirDescriptorCampoRecepcion')) {
    /**
     * Genera metadatos de UI para una columna de Recepción o Técnico.
     */
    function construirDescriptorCampoRecepcion(string $nombreColumna, string $archivoFormato = ''): array {
        $norm = normalizarTextoClavePHP($nombreColumna);
        $tipo = 'text';
        $step = 'any';

        if (in_array($norm, ['fechadefabricacion', 'fechafabricacion', 'fechademoldeo', 'fechamoldeo', 'fechadecolado', 'fechacolado', 'fechadeensayo', 'fechaensayo', 'fechaderuptura', 'fecharuptura', 'fechadefinalizacion', 'fechafinalizacion', 'fechademuestreo', 'fechamuestreo'], true)) {
            $tipo = 'date';
            $step = '';
        } elseif (in_array($norm, ['edaddias', 'edad'], true)) {
            $tipo = 'number';
            $step = '1';
        } elseif (in_array($norm, ['revenin', 'revenimientoin', 'revencm', 'revenimientocm', 'revenimiento', 'tempc', 'temperaturac', 'temperatura', 'temp'], true) || str_starts_with($norm, 'diseno')) {
            $tipo = 'number';
            $step = '0.01';
        }

        return [
            'nombre' => $nombreColumna,
            'clave' => $norm,
            'tipo' => $tipo,
            'step' => $step,
            'rol' => clasificarColumnaRecepcionOTecnico($nombreColumna, $archivoFormato),
        ];
    }
}

if (!function_exists('clasificarColumnasMatrizPorRol')) {
    /**
     * Retorna un mapa [nombreColumna => 'identidad'|'recepcion'|'tecnico'] para todas las columnas.
     *
     * @param string[] $columnas
     * @return array<string, string>
     */
    function clasificarColumnasMatrizPorRol(array $columnas, string $archivoFormato = ''): array {
        $mapa = [];
        foreach ($columnas as $col) {
            $colStr = (string)$col;
            if ($colStr === '') {
                continue;
            }
            $mapa[$colStr] = clasificarColumnaRecepcionOTecnico($colStr, $archivoFormato);
        }
        return $mapa;
    }
}

if (!function_exists('obtenerCamposRecepcionParaDetalle')) {
    /**
     * Resuelve el formato de ensayo de un detalle/producto de O/S y separa sus columnas
     * entre campos de Recepción (Órdenes de Servicio) y campos del Técnico (Operaciones).
     */
    function obtenerCamposRecepcionParaDetalle(PDO $db, ?int $idDetalleCotizacion = null, ?int $idProducto = null): array {
        $detalle = [];
        if ($idDetalleCotizacion !== null && $idDetalleCotizacion > 0) {
            $stmt = $db->prepare("
                SELECT cd.id, cd.id_producto, cd.descripcion_ensayo, cd.codigo_servicio, cd.norma_astm,
                       p.formato_id, p.nombre_comercial, p.ensayo_servicio,
                       fe.id AS fe_id, fe.nombre AS formato_nombre, fe.codigo_formato, fe.archivo_markdown
                FROM cotizacion_detalles cd
                LEFT JOIN productos p ON cd.id_producto = p.id
                LEFT JOIN formatos_ensayos fe ON p.formato_id = fe.id
                WHERE cd.id = :id
                LIMIT 1
            ");
            $stmt->execute(['id' => $idDetalleCotizacion]);
            $detalle = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        }

        if (empty($detalle) && $idProducto !== null && $idProducto > 0) {
            $stmtP = $db->prepare("
                SELECT p.id AS id_producto, p.ensayo_servicio AS descripcion_ensayo, p.codigo_servicio, p.norma_astm,
                       p.formato_id, p.nombre_comercial, p.ensayo_servicio,
                       fe.id AS fe_id, fe.nombre AS formato_nombre, fe.codigo_formato, fe.archivo_markdown
                FROM productos p
                LEFT JOIN formatos_ensayos fe ON p.formato_id = fe.id
                WHERE p.id = :pid
                LIMIT 1
            ");
            $stmtP->execute(['pid' => $idProducto]);
            $detalle = $stmtP->fetch(PDO::FETCH_ASSOC) ?: [];
        }

        $archivoMd = resolverArchivoMarkdownEnsayo($detalle);
        $formatoId = !empty($detalle['formato_id']) ? (int)$detalle['formato_id'] : null;
        $schema = obtenerEsquemaPlantillaEnsayo($archivoMd, $formatoId);

        $columnas = !empty($schema['columns']) && is_array($schema['columns'])
            ? $schema['columns']
            : ["Código laboratorio", "Nombre muestra", "Área (in²)", "Carga (lb)", "R. Compresión (lb/in²)", "R. Compresión (kg/cm²)"];

        $camposRecepcion = [];
        $camposTecnico = [];
        foreach ($columnas as $col) {
            $colStr = (string)$col;
            $rol = clasificarColumnaRecepcionOTecnico($colStr, (string)$archivoMd);
            if ($rol === 'recepcion') {
                $camposRecepcion[] = construirDescriptorCampoRecepcion($colStr, (string)$archivoMd);
            } elseif ($rol === 'tecnico') {
                $camposTecnico[] = $colStr;
            }
        }

        // Soporte para formatos basados en fixed_rows (ej. Bloques: Fecha de Fabricación, Fecha de Ensayo, Edad)
        if (empty($camposRecepcion) && !empty($schema['fixed_rows']) && is_array($schema['fixed_rows'])) {
            foreach ($schema['fixed_rows'] as $fr) {
                $desc = trim((string)($fr['Descripción'] ?? ''));
                if ($desc !== '' && clasificarColumnaRecepcionOTecnico($desc, (string)$archivoMd) === 'recepcion') {
                    $unidad = trim((string)($fr['Unidad'] ?? ''));
                    $nombreCampo = ($unidad !== '' && stripos($desc, $unidad) === false)
                        ? "{$desc} ({$unidad})"
                        : $desc;
                    $camposRecepcion[] = construirDescriptorCampoRecepcion($nombreCampo, (string)$archivoMd);
                }
            }
        }

        return [
            'formato_id' => $formatoId,
            'formato_nombre' => $detalle['formato_nombre'] ?? ($schema['ensayo_titulo'] ?? ''),
            'codigo_formato' => $schema['codigo_formato'] ?? ($detalle['codigo_formato'] ?? ''),
            'archivo_markdown' => $archivoMd,
            'columnas' => $columnas,
            'campos_recepcion' => $camposRecepcion,
            'campos_tecnico' => $camposTecnico,
        ];
    }
}

if (!function_exists('normalizarYCompletarDatosRecepcionMuestra')) {
    /**
     * Normaliza y completa derivaciones determinísticas de Recepción por espécimen:
     * - Reven. (in) <-> Reven. (cm)
     * - Fecha de Fabricación + Fecha de Ensayo -> Edad (Días)
     * - Fecha de Fabricación + Edad (Días) -> Fecha de Ensayo / Ruptura
     *
     * @param array<string, mixed> $entrada
     * @param array<int, array<string, mixed>> $camposRecepcion
     * @return array<string, string>
     */
    function normalizarYCompletarDatosRecepcionMuestra(array $entrada, array $camposRecepcion): array {
        $limpio = [];
        $nombresPermitidos = [];
        foreach ($camposRecepcion as $c) {
            $nombre = (string)($c['nombre'] ?? '');
            if ($nombre !== '') {
                $nombresPermitidos[] = $nombre;
            }
        }

        foreach ($nombresPermitidos as $nombre) {
            $val = $entrada[$nombre] ?? '';
            if (is_array($val)) {
                $val = '';
            }
            $limpio[$nombre] = trim((string)$val);
        }

        // Conservar claves adicionales ya existentes si coinciden por nombre normalizado o si el llamador envía claves de recepción/derivación
        foreach ($entrada as $k => $v) {
            $kStr = (string)$k;
            if (is_array($v)) {
                continue;
            }
            $vTrim = trim((string)$v);
            $kNorm = normalizarTextoClavePHP($kStr);
            if (!array_key_exists($kStr, $limpio) && clasificarColumnaRecepcionOTecnico($kStr) === 'recepcion') {
                $asignado = false;
                foreach ($nombresPermitidos as $nombre) {
                    if ($limpio[$nombre] === '' && normalizarTextoClavePHP($nombre) === $kNorm) {
                        $limpio[$nombre] = $vTrim;
                        $asignado = true;
                    }
                }
                if (!$asignado && $vTrim !== '') {
                    $limpio[$kStr] = $vTrim;
                }
            } elseif (!array_key_exists($kStr, $limpio) && $vTrim !== '' && in_array($kNorm, ['revencm', 'revenimientocm', 'fechadeensayo', 'fechaensayo', 'fechaderuptura', 'fecharuptura', 'fechadefinalizacion', 'fechafinalizacion', 'edaddias', 'edad'], true)) {
                $limpio[$kStr] = $vTrim;
            }
        }

        // Conversión automática Reven. (in) <-> Reven. (cm)
        $colIn = null;
        $colCm = null;
        $colFab = null;
        $colEns = null;
        $colEdad = null;

        foreach (array_unique(array_merge($nombresPermitidos, array_keys($limpio))) as $nombre) {
            $n = normalizarTextoClavePHP((string)$nombre);
            if ($colIn === null && in_array($n, ['revenin', 'revenimientoin'], true)) $colIn = (string)$nombre;
            if ($colCm === null && in_array($n, ['revencm', 'revenimientocm'], true)) $colCm = (string)$nombre;
            if ($colFab === null && in_array($n, ['fechadefabricacion', 'fechafabricacion', 'fechademoldeo', 'fechamoldeo', 'fechadecolado', 'fechacolado'], true)) $colFab = (string)$nombre;
            if ($colEns === null && in_array($n, ['fechadeensayo', 'fechaensayo', 'fechaderuptura', 'fecharuptura', 'fechadefinalizacion', 'fechafinalizacion'], true)) $colEns = (string)$nombre;
            if ($colEdad === null && in_array($n, ['edaddias', 'edad'], true)) $colEdad = (string)$nombre;
        }

        if ($colIn !== null && $colCm === null) {
            $colCm = 'Reven. (cm)';
        }
        if ($colFab !== null) {
            if ($colEns === null) $colEns = 'Fecha de Ensayo';
            if ($colEdad === null) $colEdad = 'Edad (Días)';
        }

        if ($colIn !== null && $colCm !== null) {
            $vIn = $limpio[$colIn] ?? '';
            $vCm = $limpio[$colCm] ?? '';
            if ($vIn !== '' && is_numeric($vIn) && $vCm === '') {
                $revCmCalc = class_exists(\Cycsa\Modulos\Operaciones\Servicios\ConfigCalculoLabServicio::class)
                    ? \Cycsa\Modulos\Operaciones\Servicios\ConfigCalculoLabServicio::calcularRevenimientoCm((float)$vIn)
                    : (round((float)$vIn * 2.54 * 2.0) / 2.0);
                $limpio[$colCm] = (string)$revCmCalc;
            } elseif ($vCm !== '' && is_numeric($vCm) && $vIn === '') {
                $limpio[$colIn] = (string)round((float)$vCm / 2.54, 2);
            }
        }

        // Relación Fecha Fabricación + Edad (Días) -> Fecha de Ensayo (prioridad de Recepción)
        // y compatibilidad inversa Fecha Fabricación + Fecha de Ensayo -> Edad (Días) cuando Edad viene vacía
        if ($colFab !== null && $colEns !== null && $colEdad !== null) {
            $fFab = $limpio[$colFab] ?? '';
            $fEns = $limpio[$colEns] ?? '';
            $edad = $limpio[$colEdad] ?? '';
            $tsFab = $fFab !== '' ? strtotime($fFab) : false;
            $tsEns = $fEns !== '' ? strtotime($fEns) : false;

            if ($tsFab !== false && $edad !== '' && is_numeric($edad) && (int)$edad >= 0) {
                $diasEnteros = (int)$edad;
                $limpio[$colEdad] = (string)$diasEnteros;
                $limpio[$colEns] = date('Y-m-d', strtotime($fFab . ' + ' . $diasEnteros . ' days'));
            } elseif ($tsFab !== false && $tsEns !== false) {
                $dias = (int)round(($tsEns - $tsFab) / 86400);
                if ($dias >= 0) {
                    $limpio[$colEdad] = (string)$dias;
                }
            }
        }

        // Cálculo automático de Compactación (%) = (P.V.S.Sitio / P.V.S Max) * 100 cuando ambos valores están presentes
        $colPvsMax = null;
        $colPvsSitio = null;
        $colComp = null;
        foreach (array_unique(array_merge($nombresPermitidos, array_keys($limpio))) as $nombre) {
            $n = normalizarTextoClavePHP((string)$nombre);
            if ($colPvsMax === null && str_starts_with($n, 'pvsmax')) $colPvsMax = (string)$nombre;
            if ($colPvsSitio === null && str_starts_with($n, 'pvssitio')) $colPvsSitio = (string)$nombre;
            if ($colComp === null && str_starts_with($n, 'compactacion')) $colComp = (string)$nombre;
        }
        if ($colPvsMax !== null && $colPvsSitio !== null && $colComp !== null) {
            $vMaxRaw = str_replace(',', '.', trim((string)($limpio[$colPvsMax] ?? '')));
            $vSitRaw = str_replace(',', '.', trim((string)($limpio[$colPvsSitio] ?? '')));
            if ($vMaxRaw !== '' && is_numeric($vMaxRaw) && (float)$vMaxRaw > 0 && $vSitRaw !== '' && is_numeric($vSitRaw) && (float)$vSitRaw > 0) {
                $limpio[$colComp] = (string)min(100, (int)round(((float)$vSitRaw / (float)$vMaxRaw) * 100.0));
            }
        }

        return array_filter($limpio, static fn($v) => $v !== '');
    }
}

if (!function_exists('construirMapaDatosRecepcionPorHoja')) {
    /**
     * Obtiene un mapa indexado por código de muestra en mayúsculas con los datos
     * de recepción guardados para una Hoja RT-FM-13.
     *
     * @return array<string, array<string, string>>
     */
    function construirMapaDatosRecepcionPorHoja(PDO $db, int $idHoja): array {
        if ($idHoja <= 0) {
            return [];
        }

        $mapa = [];
        try {
            $cols = $db->query("SHOW COLUMNS FROM hojas_solicitud_detalles LIKE 'datos_recepcion_json'")->fetchAll();
            if (!empty($cols)) {
                $stmt = $db->prepare("SELECT codigo_muestra, datos_recepcion_json FROM hojas_solicitud_detalles WHERE id_hoja_solicitud = :hid ORDER BY orden ASC, id ASC");
                $stmt->execute(['hid' => $idHoja]);
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $cod = strtoupper(trim((string)($row['codigo_muestra'] ?? '')));
                    $dec = !empty($row['datos_recepcion_json']) ? json_decode((string)$row['datos_recepcion_json'], true) : null;
                    if ($cod !== '' && is_array($dec) && !empty($dec)) {
                        $mapa[$cod] = $dec;
                    }
                }
            }
        } catch (\Throwable $e) {
            // Retrocompatibilidad si aún no existe columna
        }

        // Complementar con muestras_json si alguna muestra lo trae allí
        $stmtHs = $db->prepare("SELECT muestras_json FROM hojas_solicitud WHERE id = :hid LIMIT 1");
        $stmtHs->execute(['hid' => $idHoja]);
        $mJson = $stmtHs->fetchColumn();
        $mArr = is_string($mJson) ? (json_decode($mJson, true) ?: []) : [];
        foreach ($mArr as $m) {
            $cod = strtoupper(trim((string)($m['nombre_muestra'] ?? ($m['codigo_muestra'] ?? ''))));
            if ($cod !== '' && !empty($m['datos_recepcion']) && is_array($m['datos_recepcion'])) {
                $mapa[$cod] = array_merge($m['datos_recepcion'], $mapa[$cod] ?? []);
            }
        }

        return $mapa;
    }
}

if (!function_exists('fusionarDatosRecepcionEnFilaMatriz')) {
    /**
     * Inserta o actualiza las columnas de Recepción dentro de una fila de matriz técnica,
     * manteniendo intactos los campos técnicos capturados en Operaciones.
     *
     * @param array<string, mixed> $fila
     * @param array<string, string> $datosRecepcion
     * @param string[] $columnasFormato
     * @return array<string, mixed>
     */
    function fusionarDatosRecepcionEnFilaMatriz(array $fila, array $datosRecepcion, array $columnasFormato = [], bool $sobrescribirRecepcion = false, string $archivoFormato = ''): array {
        if (empty($datosRecepcion)) {
            return $fila;
        }

        $clavesDerivadasRecepcion = ['revencm', 'revenimientocm', 'fechadeensayo', 'fechaensayo', 'fechaderuptura', 'fecharuptura', 'edaddias', 'edad'];
        $destinos = !empty($columnasFormato) ? $columnasFormato : array_keys($datosRecepcion);
        foreach ($destinos as $colDest) {
            $colStr = (string)$colDest;
            $colNorm = normalizarTextoClavePHP($colStr);
            $esRec = clasificarColumnaRecepcionOTecnico($colStr, $archivoFormato) === 'recepcion';
            $esDerivada = in_array($colNorm, $clavesDerivadasRecepcion, true);
            if (!$esRec && !$esDerivada) {
                continue;
            }
            $valRec = buscarValorEnFilaPHP($datosRecepcion, $colStr);
            if ($valRec !== '') {
                $actual = isset($fila[$colStr]) ? trim((string)$fila[$colStr]) : '';
                if (($esRec && $sobrescribirRecepcion) || $actual === '' || in_array($colNorm, ['revencm', 'revenimientocm'], true)) {
                    $fila[$colStr] = $valRec;
                }
            }
        }

        foreach ($datosRecepcion as $kRec => $vRec) {
            $kStr = (string)$kRec;
            $kNorm = normalizarTextoClavePHP($kStr);
            $esRec = clasificarColumnaRecepcionOTecnico($kStr, $archivoFormato) === 'recepcion';
            $esDerivada = in_array($kNorm, $clavesDerivadasRecepcion, true);
            if ($vRec !== '' && ($esRec || $esDerivada)) {
                if (!empty($columnasFormato)) {
                    $encontrada = false;
                    foreach ($columnasFormato as $colFmt) {
                        if (normalizarTextoClavePHP((string)$colFmt) === $kNorm) {
                            $encontrada = true;
                            break;
                        }
                    }
                    if (!$encontrada) {
                        continue;
                    }
                }
                $actual = isset($fila[$kStr]) ? trim((string)$fila[$kStr]) : '';
                if (($esRec && $sobrescribirRecepcion) || $actual === '' || in_array($kNorm, ['revencm', 'revenimientocm'], true)) {
                    $fila[$kStr] = (string)$vRec;
                }
            }
        }

        return $fila;
    }
}

if (!function_exists('sincronizarDatosRecepcionEnMatriz')) {
    /**
     * Sincroniza los datos de recepción capturados en Órdenes de Servicio para una RT-FM-13
     * hacia filas existentes de cotizacion_detalles.resultados_json (si el técnico ya creó la matriz)
     * y hacia lotes_muestras / especimenes en Laboratorio si ya ingresaron.
     *
     * @param array<string, array<string, string>> $datosPorCodigo
     */
    function sincronizarDatosRecepcionEnMatriz(PDO $db, int $idHoja, array $datosPorCodigo): void {
        if ($idHoja <= 0 || empty($datosPorCodigo)) {
            return;
        }

        $stmtHoja = $db->prepare("SELECT id, id_os, id_detalle_cotizacion, id_producto, muestras_json FROM hojas_solicitud WHERE id = :hid LIMIT 1");
        $stmtHoja->execute(['hid' => $idHoja]);
        $hoja = $stmtHoja->fetch(PDO::FETCH_ASSOC);
        if (!$hoja) {
            return;
        }
        $idOsHoja = (int)($hoja['id_os'] ?? 0);

        $detallesDestino = [];
        $idDetalleHoja = (int)($hoja['id_detalle_cotizacion'] ?? 0);
        if ($idDetalleHoja > 0) {
            $detallesDestino[$idDetalleHoja] = true;
        }
        try {
            $stmtDetsMulti = $db->prepare("SELECT DISTINCT id_detalle_cotizacion FROM hojas_solicitud_detalles WHERE id_hoja_solicitud = :hid AND id_detalle_cotizacion IS NOT NULL AND id_detalle_cotizacion > 0");
            $stmtDetsMulti->execute(['hid' => $idHoja]);
            foreach ($stmtDetsMulti->fetchAll(PDO::FETCH_COLUMN) as $detIdCol) {
                if ((int)$detIdCol > 0) {
                    $detallesDestino[(int)$detIdCol] = true;
                }
            }
        } catch (\Throwable $e) {
            // Retrocompatibilidad
        }

        foreach (array_keys($detallesDestino) as $idDetalle) {
            $stmtDet = $db->prepare("
                SELECT cd.id, cd.id_producto, cd.descripcion_ensayo, cd.codigo_servicio, cd.norma_astm, cd.resultados_json,
                       fe.archivo_markdown, fe.nombre AS formato_nombre, fe.codigo_formato AS codigo_documento
                FROM cotizacion_detalles cd
                LEFT JOIN productos p ON cd.id_producto = p.id
                LEFT JOIN formatos_ensayos fe ON p.formato_id = fe.id
                WHERE cd.id = :id LIMIT 1
            ");
            $stmtDet->execute(['id' => (int)$idDetalle]);
            $detRow = $stmtDet->fetch(PDO::FETCH_ASSOC);
            if (!$detRow) {
                continue;
            }

            $infoCampos = obtenerCamposRecepcionParaDetalle($db, (int)$idDetalle, !empty($detRow['id_producto']) ? (int)$detRow['id_producto'] : (!empty($hoja['id_producto']) ? (int)$hoja['id_producto'] : null));
            $columnasFormato = $infoCampos['columnas'] ?? [];
            $archivoMdDet = (string)($infoCampos['archivo_markdown'] ?? ($detRow['archivo_markdown'] ?? ''));

            $resJson = obtenerResultadosJsonMatriz($db, (int)$idDetalle, $idHoja, isset($detRow['resultados_json']) ? (string)$detRow['resultados_json'] : null);
            $dec = is_string($resJson) ? (json_decode($resJson, true) ?: []) : [];
            $filas = isset($dec['filas']) && is_array($dec['filas']) ? $dec['filas'] : (isset($dec[0]) && is_array($dec[0]) ? $dec : []);

            // Mapear filas existentes en resultados_json por código de muestra
            $indicePorCodigo = [];
            foreach ($filas as $idxF => $fExist) {
                if (!is_array($fExist)) continue;
                $codF = strtoupper(trim((string)($fExist['Código laboratorio'] ?? ($fExist['Codigo laboratorio'] ?? ($fExist['codigo_lab'] ?? '')))));
                if ($codF !== '') {
                    $indicePorCodigo[$codF] = $idxF;
                }
            }

            // Obtener las muestras asignadas específicamente a este producto/detalle
            $muestrasAsignadas = $idOsHoja > 0
                ? obtenerMuestrasHojaParaDetalle($db, $idOsHoja, (int)$idDetalle, $hoja)
                : [];

            $huboCambios = false;
            // 1. Actualizar filas existentes con datos de recepción recientes
            foreach ($filas as $idx => $fila) {
                if (!is_array($fila)) continue;
                $codFila = strtoupper(trim((string)($fila['Código laboratorio'] ?? ($fila['Codigo laboratorio'] ?? ($fila['codigo_lab'] ?? '')))));
                $recMuestra = $codFila !== '' && isset($datosPorCodigo[$codFila]) ? $datosPorCodigo[$codFila] : null;
                if ($recMuestra !== null) {
                    $filas[$idx] = fusionarDatosRecepcionEnFilaMatriz($fila, $recMuestra, $columnasFormato, true, $archivoMdDet);
                    if (!empty($recMuestra['Nombre muestra'])) {
                        $filas[$idx]['Nombre muestra'] = (string)$recMuestra['Nombre muestra'];
                    }
                    $huboCambios = true;
                }
            }

            // 2. Crear automáticamente filas en la matriz para muestras asignadas que aún no existían en resultados_json
            foreach ($muestrasAsignadas as $mAsig) {
                $codOrig = trim((string)($mAsig['codigo_muestra'] ?? ''));
                $codKey = strtoupper($codOrig);
                if ($codKey === '' || isset($indicePorCodigo[$codKey])) {
                    continue;
                }
                $recMuestra = $datosPorCodigo[$codKey] ?? null;
                if ($recMuestra === null && !empty($mAsig['datos_recepcion_json'])) {
                    $decM = json_decode((string)$mAsig['datos_recepcion_json'], true);
                    if (is_array($decM) && !empty($decM)) {
                        $recMuestra = $decM;
                    }
                }
                if (empty($recMuestra)) {
                    continue;
                }

                $nuevaFila = [];
                foreach ($columnasFormato as $colF) {
                    $nuevaFila[(string)$colF] = '';
                }
                $colCod = in_array('Código laboratorio', $columnasFormato, true) ? 'Código laboratorio' : (in_array('Codigo Lab', $columnasFormato, true) ? 'Codigo Lab' : 'Código laboratorio');
                $nuevaFila[$colCod] = $codOrig;
                if (str_ends_with($codKey, '-CR')) {
                    $nuevaFila['_es_replica'] = true;
                    $nuevaFila['_muestra_origen'] = trim((string)preg_replace('/-CR$/i', '', $codOrig));
                }
                $nomMuestraNuevo = trim((string)($recMuestra['Nombre muestra'] ?? ($mAsig['descripcion_ubicacion'] ?? '')));
                if ($nomMuestraNuevo !== '') {
                    $nuevaFila['Nombre muestra'] = $nomMuestraNuevo;
                }
                $nuevaFila = fusionarDatosRecepcionEnFilaMatriz($nuevaFila, $recMuestra, $columnasFormato, true, $archivoMdDet);
                $filas[] = $nuevaFila;
                $indicePorCodigo[$codKey] = count($filas) - 1;
                $huboCambios = true;
            }

            if ($huboCambios) {
                if (!isset($dec['filas']) || !is_array($dec)) {
                    $dec = ['version_actual' => 1, 'filas' => $filas];
                } else {
                    $dec['filas'] = $filas;
                    if (!isset($dec['version_actual'])) {
                        $dec['version_actual'] = 1;
                    }
                }
                // Si la matriz aún no tenía estado de revisión:
                // - Compactación (se llena 100% en Recepción) pasa a 'en_revision' lista para aprobar en Operaciones.
                // - Otros ensayos (Concreto, Suelos) quedan en 'borrador' para que Captura Técnica complete mediciones.
                if (empty($dec['revision']) || !is_array($dec['revision']) || empty($dec['revision']['estado'])) {
                    $esCompDet = function_exists('esItemCompactacion') ? esItemCompactacion($detRow) : false;
                    $dec['revision'] = [
                        'estado' => $esCompDet ? 'en_revision' : 'borrador',
                        'fecha_envio' => date('Y-m-d H:i:s'),
                        'usuario_envio' => $_SESSION['usuario_nombre'] ?? 'Recepción / Atención al Cliente',
                        'historial' => [],
                    ];
                }
                guardarResultadosJsonMatriz($db, $idOsHoja, (int)$idDetalle, $idHoja, json_encode($dec, JSON_UNESCAPED_UNICODE));
            }
        }

        // Sincronizar con lotes_muestras / especimenes / plan_rotura_edades si ya fueron recibidos en Laboratorio
        try {
            $stmtRm = $db->prepare("
                SELECT rm.id, rm.codigo_muestra, lm.fecha_moldeo
                FROM recepcion_muestras rm
                LEFT JOIN lotes_muestras lm ON lm.id_recepcion = rm.id
                WHERE rm.id_hoja = :hid
            ");
            $stmtRm->execute(['hid' => $idHoja]);
            $recepciones = $stmtRm->fetchAll(PDO::FETCH_ASSOC);
            $tieneColRevCm = false;
            try {
                $chkRevCm = $db->query("SHOW COLUMNS FROM lotes_muestras LIKE 'revenimiento_cm'");
                $tieneColRevCm = $chkRevCm && (bool)$chkRevCm->fetch(PDO::FETCH_ASSOC);
            } catch (\Throwable $e) {
                $tieneColRevCm = false;
            }
            foreach ($recepciones as $rm) {
                $codOrigRm = trim((string)($rm['codigo_muestra'] ?? ''));
                $cod = strtoupper($codOrigRm);
                if ($cod === '' || empty($datosPorCodigo[$cod])) {
                    continue;
                }
                $dr = $datosPorCodigo[$cod];
                $revIn = null;
                $revCm = null;
                $tempC = null;
                $diseno = null;
                $fMoldeo = null;
                $edadDias = null;
                $fEnsayoRec = null;

                foreach ($dr as $k => $v) {
                    $kn = normalizarTextoClavePHP((string)$k);
                    $vStr = trim((string)$v);
                    if ($vStr === '') {
                        continue;
                    }
                    if ($revIn === null && in_array($kn, ['revenin', 'revenimientoin'], true) && is_numeric($vStr)) $revIn = (float)$vStr;
                    if ($revCm === null && in_array($kn, ['revencm', 'revenimientocm'], true) && is_numeric($vStr)) $revCm = (float)$vStr;
                    if ($tempC === null && in_array($kn, ['tempc', 'temperaturac', 'temperatura', 'temp'], true) && is_numeric($vStr)) $tempC = (float)$vStr;
                    if ($diseno === null && str_starts_with($kn, 'diseno')) $diseno = $vStr;
                    if ($fMoldeo === null && in_array($kn, ['fechadefabricacion', 'fechafabricacion', 'fechademoldeo', 'fechamoldeo', 'fechadecolado', 'fechacolado'], true) && strtotime($vStr) !== false) {
                        $fMoldeo = date('Y-m-d', strtotime($vStr));
                    }
                    if ($edadDias === null && in_array($kn, ['edaddias', 'edad', 'dias', 'diasensayo'], true)) {
                        if (preg_match('/(\d+)/', $vStr, $mEd) && (int)$mEd[1] > 0) {
                            $edadDias = (int)$mEd[1];
                        }
                    }
                    if ($fEnsayoRec === null && in_array($kn, ['fechadeensayo', 'fechaensayo', 'fechaderotura', 'fecharotura'], true) && strtotime($vStr) !== false) {
                        $fEnsayoRec = date('Y-m-d', strtotime($vStr));
                    }
                }

                if ($revIn !== null && $revCm === null) {
                    $revCm = class_exists(\Cycsa\Modulos\Operaciones\Servicios\ConfigCalculoLabServicio::class)
                        ? \Cycsa\Modulos\Operaciones\Servicios\ConfigCalculoLabServicio::calcularRevenimientoCm($revIn)
                        : (round($revIn * 2.54 * 2.0) / 2.0);
                }

                if ($revIn !== null || $revCm !== null || $tempC !== null || $diseno !== null || $fMoldeo !== null) {
                    $sets = [];
                    $paramsLm = ['id_rec' => (int)$rm['id']];
                    if ($revIn !== null) { $sets[] = "revenimiento_in = :rev"; $paramsLm['rev'] = $revIn; }
                    if ($tieneColRevCm && $revCm !== null) { $sets[] = "revenimiento_cm = :rev_cm"; $paramsLm['rev_cm'] = $revCm; }
                    if ($tempC !== null) { $sets[] = "temperatura_c = :temp"; $paramsLm['temp'] = $tempC; }
                    if ($diseno !== null) { $sets[] = "diseno_resistencia = :dis"; $paramsLm['dis'] = $diseno; }
                    if ($fMoldeo !== null) { $sets[] = "fecha_moldeo = :fmol"; $paramsLm['fmol'] = $fMoldeo; }
                    if (!empty($sets)) {
                        $db->prepare("UPDATE lotes_muestras SET " . implode(', ', $sets) . " WHERE id_recepcion = :id_rec")
                           ->execute($paramsLm);
                    }
                }

                // Sincronizar días (Edad en Días) y Fecha de Ensayo puestos por Recepción hacia el plan de Laboratorio
                $fMolBase = $fMoldeo ?? (!empty($rm['fecha_moldeo']) ? date('Y-m-d', strtotime((string)$rm['fecha_moldeo'])) : date('Y-m-d'));
                $fProgLab = null;
                if ($edadDias !== null && $edadDias > 0) {
                    $fProgLab = date('Y-m-d', strtotime($fMolBase . " + {$edadDias} days"));
                } elseif ($fEnsayoRec !== null) {
                    $fProgLab = $fEnsayoRec;
                    $diffCalc = (int)round((strtotime($fProgLab) - strtotime($fMolBase)) / 86400);
                    if ($diffCalc > 0) {
                        $edadDias = $diffCalc;
                    }
                }
                if ($edadDias !== null && $edadDias > 0 && $fProgLab !== null && function_exists('sincronizarEspecimenYPlanFila')) {
                    sincronizarEspecimenYPlanFila($db, (int)$rm['id'], $codOrigRm, [
                        'edad_dias' => $edadDias,
                        'fecha_rotura_programada' => $fProgLab,
                        'fecha_fabricacion' => $fMolBase,
                    ]);
                }
            }
        } catch (\Throwable $e) {
            // No bloquear flujo principal si la estructura de lotes aún no aplica
        }
    }
}

if (!function_exists('calcularFechaFinPorMesesOS')) {
    /**
     * Calcula la fecha de finalización sumando N meses exactos a la fecha de inicio.
     */
    function calcularFechaFinPorMesesOS(string $fechaInicio, int $meses): string {
        $mesesValidos = max(1, min(120, $meses));
        try {
            $dt = new \DateTimeImmutable($fechaInicio);
            return $dt->modify("+{$mesesValidos} months")->format('Y-m-d');
        } catch (\Throwable $e) {
            return date('Y-m-d', strtotime("+{$mesesValidos} months"));
        }
    }
}

if (!function_exists('calcularVigenciaContratoOS')) {
    /**
     * Calcula duración en meses, días restantes y estado de vigencia para un contrato de O/S.
     *
     * @param array<string, mixed> $os
     * @return array<string, mixed>
     */
    function calcularVigenciaContratoOS(array $os, ?string $fechaReferencia = null): array {
        $tipoContrato = (string)($os['tipo_contrato'] ?? 'Puntual');
        $esMultimes = !empty($os['es_multimes']) || in_array($tipoContrato, ['Marco', 'Contrato Activo', 'Contrato Largo', 'Abierto'], true);

        $fechaInicio = !empty($os['fecha_inicio']) ? date('Y-m-d', strtotime((string)$os['fecha_inicio'])) : null;
        $fechaFin = !empty($os['fecha_fin']) ? date('Y-m-d', strtotime((string)$os['fecha_fin'])) : null;
        $periodicidad = !empty($os['periodicidad']) ? trim((string)$os['periodicidad']) : 'Mensual';
        $duracionMeses = !empty($os['duracion_meses']) ? (int)$os['duracion_meses'] : 0;

        if ($esMultimes && $fechaInicio !== null && $fechaFin === null && $duracionMeses > 0) {
            $fechaFin = calcularFechaFinPorMesesOS($fechaInicio, $duracionMeses);
        }

        if ($duracionMeses <= 0 && $fechaInicio !== null && $fechaFin !== null) {
            try {
                $d1 = new \DateTimeImmutable($fechaInicio);
                $d2 = new \DateTimeImmutable($fechaFin);
                if ($d2 >= $d1) {
                    $diff = $d1->diff($d2);
                    $duracionMeses = max(1, ($diff->y * 12) + $diff->m + ($diff->d >= 15 ? 1 : 0));
                }
            } catch (\Throwable $e) {
                $duracionMeses = 1;
            }
        }

        if (!$esMultimes) {
            return [
                'es_contrato_largo' => false,
                'tipo_contrato' => $tipoContrato ?: 'Puntual',
                'duracion_meses' => null,
                'fecha_inicio' => $fechaInicio,
                'fecha_fin' => $fechaFin,
                'periodicidad' => $periodicidad,
                'dias_restantes' => null,
                'dias_totales' => null,
                'progreso_porcentaje' => 0,
                'estado_vigencia' => 'no_aplica',
                'etiqueta_corta' => 'Puntual',
            ];
        }

        $hoyStr = $fechaReferencia ?: date('Y-m-d');
        $diasRestantes = null;
        $diasTotales = null;
        $progreso = 0;
        $estadoVigencia = 'vigente';

        if ($fechaFin !== null) {
            try {
                $hoyDt = new \DateTimeImmutable($hoyStr);
                $finDt = new \DateTimeImmutable($fechaFin);
                $diasRestantes = (int)$hoyDt->diff($finDt)->format('%r%a');

                if ($fechaInicio !== null) {
                    $iniDt = new \DateTimeImmutable($fechaInicio);
                    $diasTotales = max(1, (int)$iniDt->diff($finDt)->days);
                    $diasTranscurridos = max(0, (int)$iniDt->diff($hoyDt)->format('%r%a'));
                    $progreso = min(100, max(0, (int)round(($diasTranscurridos / $diasTotales) * 100)));
                }

                if ($diasRestantes < 0) {
                    $estadoVigencia = 'vencido';
                } elseif ($diasRestantes <= 15) {
                    $estadoVigencia = 'por_vencer';
                } else {
                    $estadoVigencia = 'vigente';
                }
            } catch (\Throwable $e) {
                $diasRestantes = null;
            }
        }

        $partes = ['Contrato Largo'];
        if ($duracionMeses > 0) {
            $partes[] = $duracionMeses . ($duracionMeses === 1 ? ' mes' : ' meses');
        }
        if ($fechaFin !== null) {
            $partes[] = 'Fin ' . date('d/m/Y', strtotime($fechaFin));
        }

        return [
            'es_contrato_largo' => true,
            'tipo_contrato' => $tipoContrato ?: 'Marco',
            'duracion_meses' => $duracionMeses > 0 ? $duracionMeses : null,
            'fecha_inicio' => $fechaInicio,
            'fecha_fin' => $fechaFin,
            'periodicidad' => $periodicidad,
            'dias_restantes' => $diasRestantes,
            'dias_totales' => $diasTotales,
            'progreso_porcentaje' => $progreso,
            'estado_vigencia' => $estadoVigencia,
            'etiqueta_corta' => implode(' · ', $partes),
        ];
    }
}

if (!function_exists('esLineaComercialServicioMensual')) {
    /**
     * Determina si un registro de `cotizacion_detalles` corresponde a la línea comercial genérica
     * de cobro de Servicio Mensual (sin producto técnico del catálogo), usada únicamente para
     * cotización (RG-FM-31) y facturación, y que NO debe contarse ni listarse como producto/ensayo
     * operativo en O/S, RT-FM-13, RT-FM-60, Datos de Recepción, Operaciones o Laboratorio.
     */
    function esLineaComercialServicioMensual(array $item): bool {
        $idProducto = (int)($item['id_producto'] ?? ($item['producto_id'] ?? 0));
        if ($idProducto > 0) {
            return false;
        }
        if (!empty($item['es_incluido_anexo_mensual']) && (int)$item['es_incluido_anexo_mensual'] === 1) {
            return false;
        }
        $obs = trim((string)($item['observaciones'] ?? ''));
        if ($obs === 'Incluido en Servicio Mensual') {
            return false;
        }
        $desc = mb_strtolower(trim((string)($item['descripcion_ensayo'] ?? ($item['nombre_ensayo'] ?? ($item['nombre'] ?? '')))), 'UTF-8');
        if ($desc === '') {
            return false;
        }
        return str_contains($desc, 'servicio mensual de laboratorio')
            || (bool)preg_match('/servicio\s+mensual\s+.*(in\s+situ|laboratorio|alcance)/u', $desc);
    }
}

if (!function_exists('esDetalleCantidadIlimitada')) {
    /**
     * Determina si un producto/ensayo de `cotizacion_detalles` debe mostrarse con símbolo
     * de infinito (∞) o con su cantidad numérica fija.
     * - En modalidad puntual (no mensual y no incluido en anexo mensual): siempre numérico (false).
     * - En servicio mensual:
     *   - cantidad_ilimitada === 0 => cantidad fija ingresada por el usuario (false, mostrar dígito).
     *   - cantidad_ilimitada === 1 => ilimitada (true, mostrar ∞).
     *   - cantidad_ilimitada === null (registros legados) => ilimitada (true, mostrar ∞).
     */
    function esDetalleCantidadIlimitada(array $detalle, bool $esMensual = false): bool {
        $esAnexoMens = !empty($detalle['es_incluido_anexo_mensual']) && (int)$detalle['es_incluido_anexo_mensual'] === 1;
        if (!$esMensual && !$esAnexoMens) {
            return false;
        }
        if (array_key_exists('cantidad_ilimitada', $detalle) && $detalle['cantidad_ilimitada'] !== null && $detalle['cantidad_ilimitada'] !== '') {
            return (int)$detalle['cantidad_ilimitada'] === 1;
        }
        if (isset($detalle['cantidad']) && is_numeric($detalle['cantidad']) && (float)$detalle['cantidad'] > 1.0001) {
            return false;
        }
        return true;
    }
}

if (!function_exists('formatearCantidadDetalleLimpia')) {
    /**
     * Formatea una cantidad numérica de producto/ensayo sin ceros decimales innecesarios
     * (ej. 5.00 -> "5", 12.50 -> "12.5").
     */
    function formatearCantidadDetalleLimpia(mixed $cantidad): string {
        $val = (float)($cantidad ?? 1);
        if (abs($val - round($val)) < 0.0001) {
            return number_format(round($val), 0, '.', '');
        }
        return rtrim(rtrim(number_format($val, 2, '.', ''), '0'), '.');
    }
}

if (!function_exists('filtrarEnsayosOperativosSinLineaMensual')) {
    /**
     * Filtra un listado de detalles/ensayos de cotización para uso OPERATIVO (O/S, RT-FM-13, RT-FM-60,
     * Datos de Recepción, Operaciones, Captura Técnica y Laboratorio), excluyendo la línea comercial
     * genérica de cobro de Servicio Mensual cuando existen productos/ensayos operativos reales
     * (o siempre si $siempreExcluirComercial es true).
     *
     * @param array<int, array<string, mixed>> $detalles
     * @return array<int, array<string, mixed>>
     */
    function filtrarEnsayosOperativosSinLineaMensual(array $detalles, bool $siempreExcluirComercial = false): array {
        if (empty($detalles)) {
            return [];
        }
        $operativos = array_values(array_filter(
            $detalles,
            static fn($d): bool => is_array($d) && !esLineaComercialServicioMensual($d)
        ));
        if (!empty($operativos)) {
            return $operativos;
        }
        return $siempreExcluirComercial ? [] : array_values($detalles);
    }
}

if (!function_exists('obtenerEstadoRevisionRecepcionHoja')) {
    /**
     * Devuelve el estado normalizado de revisión de Recepción de una hoja RT-FM-13:
     * 'borrador' | 'en_revision' | 'devuelta' | 'aprobada'.
     */
    function obtenerEstadoRevisionRecepcionHoja(array $hoja): string {
        $raw = strtolower(trim((string)($hoja['estado_revision_recepcion'] ?? '')));
        if (in_array($raw, ['borrador', 'en_revision', 'devuelta', 'aprobada'], true)) {
            if ($raw === 'borrador' && (int)($hoja['recepcion_completa'] ?? 0) === 1 && empty($hoja['fecha_envio_revision_recepcion'])) {
                return 'aprobada';
            }
            return $raw;
        }
        return ((int)($hoja['recepcion_completa'] ?? 0) === 1) ? 'aprobada' : 'borrador';
    }
}

if (!function_exists('verificarAprobacionCompletaParaInformes')) {
    /**
     * Valida el candado unificado de Operaciones:
     * Para emitir un informe oficial, tanto los datos de Recepción (RT-FM-13) como los
     * resultados de Captura Técnica deben haber sido revisados y aprobados en Operaciones.
     *
     * @return array{
     *   aprobado: bool,
     *   recepcion_aprobada: bool,
     *   captura_aprobada: bool,
     *   estado_recepcion: string,
     *   estado_captura: string,
     *   motivo_bloqueo: string
     * }
     */
    function verificarAprobacionCompletaParaInformes(PDO $db, int $idHoja, int $idDetalle = 0): array {
        if ($idHoja <= 0) {
            return [
                'aprobado' => true,
                'recepcion_aprobada' => true,
                'captura_aprobada' => true,
                'estado_recepcion' => 'aprobada',
                'estado_captura' => 'aprobada',
                'motivo_bloqueo' => '',
            ];
        }

        // DDL desacoplado de peticiones web (BAS-04): las migraciones corren vía CLI / /migraciones.

        $stmtH = $db->prepare("SELECT * FROM hojas_solicitud WHERE id = :id LIMIT 1");
        $stmtH->execute(['id' => $idHoja]);
        $hoja = $stmtH->fetch(PDO::FETCH_ASSOC);
        if (!$hoja) {
            return [
                'aprobado' => true,
                'recepcion_aprobada' => true,
                'captura_aprobada' => true,
                'estado_recepcion' => 'aprobada',
                'estado_captura' => 'aprobada',
                'motivo_bloqueo' => '',
            ];
        }

        $estadoRec = obtenerEstadoRevisionRecepcionHoja($hoja);
        $recepcionAprobada = ($estadoRec === 'aprobada');

        // Determinar detalles técnicos asociados a la hoja
        $detIds = [];
        if ($idDetalle > 0) {
            $detIds[$idDetalle] = true;
        } else {
            if (!empty($hoja['id_detalle_cotizacion'])) {
                $detIds[(int)$hoja['id_detalle_cotizacion']] = true;
            }
            try {
                $stD = $db->prepare("SELECT DISTINCT id_detalle_cotizacion FROM hojas_solicitud_detalles WHERE id_hoja_solicitud = :hid AND id_detalle_cotizacion > 0");
                $stD->execute(['hid' => $idHoja]);
                foreach ($stD->fetchAll(PDO::FETCH_COLUMN) as $did) {
                    if ((int)$did > 0) {
                        $detIds[(int)$did] = true;
                    }
                }
            } catch (\Throwable $e) {
            }
        }

        $capturaAprobada = true;
        $estadoCaptura = 'aprobada';
        $totalEval = 0;
        $aprobEval = 0;
        $enRevEval = 0;
        $devEval = 0;

        foreach (array_keys($detIds) as $did) {
            $stCd = $db->prepare("SELECT id, id_producto, descripcion_ensayo, resultados_json, observaciones FROM cotizacion_detalles WHERE id = :id LIMIT 1");
            $stCd->execute(['id' => (int)$did]);
            $cdRow = $stCd->fetch(PDO::FETCH_ASSOC);
            if (!$cdRow || esLineaComercialServicioMensual($cdRow)) {
                continue;
            }
            $totalEval++;
            $resJson = function_exists('obtenerResultadosJsonMatriz')
                ? obtenerResultadosJsonMatriz($db, (int)$did, $idHoja, isset($cdRow['resultados_json']) ? (string)$cdRow['resultados_json'] : null)
                : (string)($cdRow['resultados_json'] ?? '');
            $revInfo = function_exists('obtenerEstadoRevisionMatriz')
                ? obtenerEstadoRevisionMatriz($resJson)
                : ['estado' => 'pendiente'];
            $estM = (string)($revInfo['estado'] ?? 'pendiente');
            if ($estM === 'aprobada') {
                $aprobEval++;
            } elseif ($estM === 'en_revision') {
                $enRevEval++;
            } elseif ($estM === 'devuelta') {
                $devEval++;
            }
        }

        if ($totalEval > 0) {
            $capturaAprobada = ($aprobEval >= $totalEval);
            if ($capturaAprobada) {
                $estadoCaptura = 'aprobada';
            } elseif ($devEval > 0) {
                $estadoCaptura = 'devuelta';
            } elseif ($enRevEval > 0) {
                $estadoCaptura = 'en_revision';
            } else {
                $estadoCaptura = 'pendiente';
            }
        }

        $etqRec = [
            'borrador' => 'Recepción en borrador (sin enviar a revisión)',
            'en_revision' => 'Recepción pendiente de revisión en Operaciones',
            'devuelta' => 'Recepción devuelta con observaciones',
            'aprobada' => 'Recepción aprobada',
        ][$estadoRec] ?? $estadoRec;

        $etqCap = [
            'pendiente' => 'Captura Técnica pendiente de captura/envío',
            'borrador' => 'Captura Técnica en borrador (sin enviar a revisión)',
            'en_revision' => 'Captura Técnica pendiente de revisión en Operaciones',
            'devuelta' => 'Captura Técnica devuelta con observaciones',
            'aprobada' => 'Captura Técnica aprobada',
        ][$estadoCaptura] ?? $estadoCaptura;

        $motivos = [];
        if (!$recepcionAprobada) {
            $motivos[] = $etqRec;
        }
        if (!$capturaAprobada) {
            $motivos[] = $etqCap;
        }

        return [
            'aprobado' => ($recepcionAprobada && $capturaAprobada),
            'recepcion_aprobada' => $recepcionAprobada,
            'captura_aprobada' => $capturaAprobada,
            'estado_recepcion' => $estadoRec,
            'estado_captura' => $estadoCaptura,
            'motivo_bloqueo' => !empty($motivos)
                ? 'Aprobación pendiente en Operaciones antes de emitir el informe oficial: ' . implode(' · ', $motivos) . '.'
                : '',
        ];
    }
}





