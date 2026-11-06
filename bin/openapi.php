<?php

declare(strict_types=1);

/**
 * Genera el contrato OpenAPI de los endpoints anotados.
 *
 * Uso:
 *   php bin/openapi.php
 *   php bin/openapi.php --check
 *
 * Alcance inicial (ADR-012): auth + tickets. Los endpoints se agregan
 * anotando el controller correspondiente con atributos OpenApi\Attributes.
 */

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

$output = $root . '/public/openapi.json';
$check = in_array('--check', $argv, true);
$temporary = $root . '/var/openapi.json.tmp';

$sources = [
    $root . '/src/app/Shared/Presentation/OpenApi',
    $root . '/src/app/Identity/Presentation/Http/JwtApiController.php',
    $root . '/src/app/Identity/Presentation/Http/ApiIdentityMeController.php',
    $root . '/src/app/Support/Presentation/Http/ApiSupportTicketController.php',
];

$openapi = (new \OpenApi\Generator())->setVersion('3.1.0')->generate($sources);

if ($openapi === null) {
    fwrite(STDERR, "No se pudo generar el contrato OpenAPI.\n");
    exit(1);
}

$json = json_encode(
    json_decode($openapi->toJson(), true, 512, JSON_THROW_ON_ERROR),
    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
) . "\n";

if ($check) {
    $current = is_file($output) ? file_get_contents($output) : '';
    if ($current !== $json) {
        fwrite(STDERR, "public/openapi.json está desactualizado. Ejecuta: php bin/openapi.php\n");
        exit(1);
    }

    echo "OpenAPI actualizado.\n";
    exit(0);
}

if (!is_dir(dirname($output))) {
    mkdir(dirname($output), 0775, true);
}

file_put_contents($temporary, $json);
rename($temporary, $output);

echo sprintf("OpenAPI generado en %s\n", $output);
