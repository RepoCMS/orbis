<?php

declare(strict_types=1);

/**
 * Verifica la estructura minima de los specs del proyecto.
 *
 * Uso: php bin/spec-check.php
 * Exit 0 = sin errores (los warnings no bloquean) · Exit 1 = errores no baselined.
 *
 * Reglas: specs/README.md. Las violaciones preexistentes aceptadas viven en
 * specs/.spec-check-baseline.txt y deben eliminarse al revisar cada spec.
 */

$root = dirname(__DIR__);
$baseline = [];
$baselinePath = "$root/specs/.spec-check-baseline.txt";
if (file_exists($baselinePath)) {
    foreach (file($baselinePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line !== '' && !str_starts_with($line, '#')) {
            $baseline[$line] = true;
        }
    }
}

$errors = [];
$warnings = [];
$ok = 0;
$baselined = 0;

function record(string $key, string $message, bool $blocking = true): void
{
    global $baseline, $errors, $warnings, $baselined;

    if (isset($baseline[$key])) {
        ++$baselined;

        return;
    }

    if ($blocking) {
        $errors[] = $message;
        fwrite(STDOUT, "  [ERROR] $message\n");
    } else {
        $warnings[] = $message;
        fwrite(STDOUT, "  [WARN] $message\n");
    }
}

fwrite(STDOUT, "SPEC CHECK — specs/\n");
fwrite(STDOUT, "==================\n\n");

$specFiles = glob("$root/specs/*/spec.md") ?: [];
sort($specFiles);
$ids = [];

foreach ($specFiles as $file) {
    $dir = basename(dirname($file));
    $content = (string) file_get_contents($file);
    $relative = "specs/$dir/spec.md";
    $before = count($errors) + count($warnings);

    if (!preg_match('/^(\d{3})([a-z]?)-/', $dir, $matches)) {
        record("$dir|invalid-id", "$relative: la carpeta no cumple {NNN}-{bc}");
    } else {
        $id = $matches[1].$matches[2];
        $ids[$id][] = $dir;
    }

    if (!preg_match('/\*\*Status\*\*\s*:\s*(.+)/i', $content, $matches)) {
        record("$dir|missing-status", "$relative: falta **Status**");
    } else {
        $status = strtolower(trim($matches[1]));
        $canonical = ['draft', 'approved', 'implemented', 'deprecated', 'superseded'];
        $isCanonical = false;
        foreach ($canonical as $candidate) {
            if (str_starts_with($status, $candidate)) {
                $isCanonical = true;
                break;
            }
        }
        if (!$isCanonical) {
            record("$dir|non-canonical-status", "$relative: status no canonico ($status)", false);
        }
    }

    if (!preg_match('/^##\s+.*(business rules|reglas de negocio)\b/mi', $content)) {
        record("$dir|missing-business-rules", "$relative: falta seccion Business Rules / Reglas de Negocio");
    }

    if (!preg_match('/^##\s+.*\bwiring\b/mi', $content)) {
        record("$dir|missing-wiring", "$relative: falta seccion Wiring");
    }

    $after = count($errors) + count($warnings);
    if ($after === $before) {
        ++$ok;
        fwrite(STDOUT, "  [OK] $relative\n");
    }
}

foreach ($ids as $id => $dirs) {
    if (count($dirs) > 1) {
        record("id:$id|duplicate-id", sprintf('ID %s duplicado: %s', $id, implode(', ', $dirs)));
    }
}

fwrite(STDOUT, "\n========================================\n");
fwrite(STDOUT, sprintf(
    "Specs: %d · OK: %d · Errores: %d · Warnings: %d · Baseline: %d\n",
    count($specFiles),
    $ok,
    count($errors),
    count($warnings),
    $baselined,
));

if ($errors !== []) {
    fwrite(STDERR, "SPEC CHECK FALLIDO — corrige los errores no baselined.\n");
    exit(1);
}

fwrite(STDOUT, "SPEC CHECK OK — sin errores bloqueantes.\n");
exit(0);
