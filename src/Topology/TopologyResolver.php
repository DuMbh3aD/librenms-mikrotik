<?php

namespace LibreNMS\Plugins\MikroTik\Topology;

class TopologyResolver
{
    public static function physicalPort(?string $name): ?string
    {
        $name = strtolower(trim($name ?? ''));

        if (preg_match(
            '/^(ether\d+|sfp(?:-sfpplus)?\d+|qsfp(?:plus|28)?\d+)(?=$|[-_])/',
            $name,
            $matches
        )) {
            return $matches[1];
        }

        return null;
    }

    public static function endpoint(int $deviceId, ?string $interface): ?string
    {
        $port = self::physicalPort($interface);

        return $deviceId > 0 && $port !== null
            ? $deviceId . ':' . $port
            : null;
    }

    public static function physicalConnectionKey(array $connection): ?string
    {
        $local = self::endpoint(
            (int) $connection['local_device_id'],
            $connection['local_interface']
        );

        $remote = self::endpoint(
            (int) $connection['remote_device_id'],
            $connection['remote_interface']
        );

        if ($local === null || $remote === null || $local === $remote) {
            return null;
        }

        $endpoints = [$local, $remote];
        sort($endpoints, SORT_STRING);

        return 'physical:' . implode('|', $endpoints);
    }

    public function normalizeConnections(iterable $connections): array
    {
        $unique = [];

        foreach ($connections as $connection) {
            $c = (array) $connection;

            $local = self::endpoint(
                (int) $c['local_device_id'],
                $c['local_interface']
            );

            $remote = self::endpoint(
                (int) $c['remote_device_id'],
                $c['remote_interface']
            );

            if ($local === null || $remote === null ||
                $local === $remote) {
                continue;
            }

            $endpoints = [$local, $remote];
            sort($endpoints, SORT_STRING);

            $key = implode('|', $endpoints);

            if (!isset($unique[$key])) {
                $unique[$key] = [
                    'local_endpoint' => $local,
                    'remote_endpoint' => $remote,
                    'connection' => $c,
                    'source_ids' => [],
                    'source_keys' => [],
                ];
            }

            $unique[$key]['source_ids'][] = $c['id'];

            if (!empty($c['connection_key'])) {
                $unique[$key]['source_keys'][] = $c['connection_key'];
            }
        }

        return array_values($unique);
    }

    public function resolve(
        iterable $connections,
        array $preferredParents = []
    ): array {
        $links = $this->normalizeConnections($connections);
        $neighbors = [];

        foreach ($links as $index => $link) {
            $a = $link['local_endpoint'];
            $b = $link['remote_endpoint'];

            $neighbors[$a][$b] = $index;
            $neighbors[$b][$a] = $index;
        }

        $candidates = [];

        foreach ($neighbors as $parent => $peers) {
            $members = array_keys($peers);

            $devices = array_unique(array_map(
                fn ($endpoint) => explode(':', $endpoint)[0],
                $members
            ));

            if (count($devices) < 3) {
                continue;
            }

            $mutual = 0;

            foreach ($members as $i => $a) {
                foreach (array_slice($members, $i + 1) as $b) {
                    if (isset($neighbors[$a][$b])) {
                        $mutual++;
                    }
                }
            }

            if ($mutual < 2) {
                continue;
            }

            sort($members, SORT_STRING);

            $candidates[] = [
                'parent' => $parent,
                'members' => $members,
                'evidence' => $mutual,
                'preferred' => array_search(
                    $parent, $preferredParents, true
                ),
            ];
        }

        usort($candidates, function ($a, $b) {
            $rankA = $a['preferred'] === false
                ? PHP_INT_MAX : $a['preferred'];

            $rankB = $b['preferred'] === false
                ? PHP_INT_MAX : $b['preferred'];

            return ($rankA <=> $rankB)
                ?: (count($b['members']) <=> count($a['members']))
                ?: ($b['evidence'] <=> $a['evidence'])
                ?: strcmp($a['parent'], $b['parent']);
        });

        $segments = [];
        $assigned = [];

        foreach ($candidates as $candidate) {
            $ports = array_merge(
                [$candidate['parent']],
                $candidate['members']
            );

            foreach ($ports as $port) {
                if (isset($assigned[$port])) {
                    continue 2;
                }
            }

            $segmentId = $candidate['parent'];

            foreach ($ports as $port) {
                $assigned[$port] = $segmentId;
            }

            $segments[] = $candidate;
        }

        $direct = [];
        $suppressed = [];
        $conflicts = [];

        foreach ($links as $link) {
            $a = $link['local_endpoint'];
            $b = $link['remote_endpoint'];

            if (isset($assigned[$a], $assigned[$b]) &&
                $assigned[$a] === $assigned[$b]) {
                $suppressed[] = $link;
            } elseif (isset($assigned[$a]) ||
                      isset($assigned[$b])) {
                $conflicts[] = $link;
            } else {
                $direct[] = $link;
            }
        }

        return [
            'segments' => $segments,
            'direct' => $direct,
            'suppressed' => $suppressed,
            'conflicts' => $conflicts,
        ];
    }
}
