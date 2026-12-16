<?php

require_once __DIR__ . '/../src/Topology/TopologyResolver.php';

use LibreNMS\Plugins\MikroTik\Topology\TopologyResolver;

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException("FAIL: " . $message);
    }

    echo "PASS: " . $message . PHP_EOL;
}

function linkRecord(
    int $id,
    int $local,
    string $localPort,
    int $remote,
    string $remotePort
): array {
    return [
        'id' => $id,
        'connection_key' => 'test-' . $id,
        'local_device_id' => $local,
        'local_interface' => $localPort,
        'remote_device_id' => $remote,
        'remote_interface' => $remotePort,
    ];
}

$resolver = new TopologyResolver();

check(
    TopologyResolver::physicalPort('ether6-DahuaPoe-S1') === 'ether6',
    'Renamed Ethernet port'
);

check(
    TopologyResolver::physicalPort('sfp-sfpplus1-Uplink') === 'sfp-sfpplus1',
    'Renamed SFP port'
);

check(
    TopologyResolver::physicalPort('vlan99') === null,
    'Ignore VLAN interfaces'
);

check(
    TopologyResolver::physicalPort('bridge') === null,
    'Ignore bridge interfaces'
);

$records = [
    linkRecord(1, 1, 'ether6-PoE', 2, 'ether1'),
    linkRecord(2, 2, 'ether1', 1, 'ether6'),
    linkRecord(3, 1, 'ether6', 3, 'ether1'),
    linkRecord(4, 1, 'ether6', 4, 'ether1'),
    linkRecord(5, 2, 'ether1', 3, 'ether1'),
    linkRecord(6, 2, 'ether1', 4, 'ether1'),
    linkRecord(7, 3, 'ether1', 4, 'ether1'),
    linkRecord(8, 2, 'ether2', 5, 'ether1'),
    linkRecord(9, 5, 'ether1', 2, 'ether2'),
    linkRecord(10, 1, 'vlan99', 5, 'vlan99'),
];

$normalized = $resolver->normalizeConnections($records);

check(
    count($normalized) === 7,
    'Deduplicate bidirectional LLDP records'
);

$result = $resolver->resolve(
    $records,
    ['1:ether6', '2:ether1']
);

check(
    count($result['segments']) === 1,
    'Detect one unmanaged switch'
);

check(
    $result['segments'][0]['parent'] === '1:ether6',
    'Preserve oldest saved virtual switch'
);

check(
    count($result['direct']) === 1,
    'Preserve downstream Ethernet connection'
);

check(
    $result['direct'][0]['local_endpoint'] === '2:ether2',
    'Independent physical port remains visible'
);

check(
    count($result['suppressed']) === 6,
    'Suppress redundant segment connections'
);

check(
    count($result['conflicts']) === 0,
    'No unresolved port conflicts'
);

$reversed = $resolver->resolve(
    array_reverse($records),
    ['1:ether6', '2:ether1']
);

check(
    $reversed['segments'] === $result['segments'],
    'Stable segment detection regardless of LLDP order'
);

$directOnly = $resolver->resolve([
    linkRecord(20, 1, 'ether1', 2, 'ether1'),
    linkRecord(21, 2, 'ether2', 3, 'ether1'),
]);

check(
    count($directOnly['segments']) === 0 &&
    count($directOnly['direct']) === 2,
    'Do not invent unmanaged switches'
);


$key = TopologyResolver::physicalConnectionKey(
    linkRecord(30, 1, 'ether6-DahuaPoe-S1', 2, 'ether1')
);

check(
    $key === 'physical:1:ether6|2:ether1',
    'Stable physical connection key'
);

check(
    $key === TopologyResolver::physicalConnectionKey(
        linkRecord(31, 2, 'ether1', 1, 'ether6-DahuaPoe-S1')
    ),
    'Reverse LLDP direction uses the same hidden key'
);

check(
    $key === TopologyResolver::physicalConnectionKey(
        linkRecord(32, 1, 'ether6-NewName', 2, 'ether1-Uplink')
    ),
    'Hidden key survives interface renaming'
);

check(
    $key !== TopologyResolver::physicalConnectionKey(
        linkRecord(33, 1, 'ether7', 2, 'ether1')
    ),
    'Different physical ports remain independent'
);

check(
    TopologyResolver::physicalConnectionKey(
        linkRecord(34, 1, 'vlan99', 2, 'vlan99')
    ) === null,
    'Reject non-physical hidden connection'
);

check(
    TopologyResolver::physicalConnectionKey(
        linkRecord(35, 1, 'ether6', 1, 'ether6')
    ) === null,
    'Reject identical physical endpoints'
);

echo PHP_EOL . "ALL TOPOLOGY TESTS PASSED" . PHP_EOL;
