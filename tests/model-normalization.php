<?php

require_once __DIR__ . '/../src/Topology/DeviceModelCatalog.php';

use LibreNMS\Plugins\MikroTik\Topology\DeviceModelCatalog;

$catalog = new DeviceModelCatalog();

$tests = [
    'RB3011UiAS 7.25' => 'RB3011UiAS',
    'RB3011UiAS 7.25.1' => 'RB3011UiAS',
    'RB3011UiAS 7.25.2' => 'RB3011UiAS',
    'RB3011UiAS 7.25.2 (stable)' => 'RB3011UiAS',
    'RB3011UiAS 6.49.18 (long-term)' => 'RB3011UiAS',
    'RB4011iGS+5HacQ2HnD' => 'RB4011iGS+5HacQ2HnD',
    'L009UiGS-2HaxD' => 'L009UiGS-2HaxD',
    'L009UiGS' => 'L009UiGS',
    'C53UiG+5HPaxD2HPaxD 7.25.2' => 'C53UiG+5HPaxD2HPaxD',
    'CRS326-24G-2S+' => 'CRS326-24G-2S+',
    'RB951G-2HnD' => 'RB951G-2HnD',
    'RB951Ui-2HnD' => 'RB951Ui-2HnD',
];

$failed = 0;

foreach ($tests as $input => $expected) {
    $actual = $catalog->normalizeModel($input);
    $ok = $actual === $expected;

    echo ($ok ? 'PASS' : 'FAIL') . " | $input => $actual\n";

    $failed += $ok ? 0 : 1;
}

echo "Tests: " . count($tests) . "\n";
echo "Failed: $failed\n";

exit($failed ? 1 : 0);
