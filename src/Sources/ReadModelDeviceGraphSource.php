<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Sources;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use SolutionForest\FilamentNetworkExplorer\Contracts\DeviceGraphSource;
use SolutionForest\FilamentNetworkExplorer\Data\Coordinates;
use SolutionForest\FilamentNetworkExplorer\Data\DeviceCluster;
use SolutionForest\FilamentNetworkExplorer\Data\DeviceLink;
use SolutionForest\FilamentNetworkExplorer\Data\DeviceNode;
use SolutionForest\FilamentNetworkExplorer\Data\GraphScope;
use SolutionForest\FilamentNetworkExplorer\Support\NetworkExplorerConfig;
use SolutionForest\FilamentNetworkExplorer\Support\Row;

/**
 * Generic source that reads the plugin's optional read-model tables.
 *
 * This is the default binding: install the package, run the migrations, import
 * data (for example with the demo importer), and the explorer has a working
 * data source without writing any integration code. Applications with an
 * existing schema can rebind the contract instead.
 */
final class ReadModelDeviceGraphSource implements DeviceGraphSource
{
    public function __construct(private readonly NetworkExplorerConfig $config) {}

    public function clusters(GraphScope $scope): array
    {
        $table = $this->config->tables()->deviceClusters;

        if (! Schema::hasTable($table)) {
            return [];
        }

        $rows = DB::table($table)
            ->orderBy('rank')
            ->orderBy('id')
            ->offset(max(0, $scope->offset))
            ->limit(max(1, $scope->limit))
            ->get();

        $clusters = [];

        foreach ($rows as $row) {
            $data = Row::toArray($row);

            $clusters[] = $this->mapCluster($data);
        }

        return $clusters;
    }

    public function cluster(string $clusterId, GraphScope $scope): ?DeviceCluster
    {
        $table = $this->config->tables()->deviceClusters;

        if (! Schema::hasTable($table)) {
            return null;
        }

        $row = DB::table($table)->where('id', $clusterId)->first();

        if (! is_object($row)) {
            return null;
        }

        $devices = $this->devices($clusterId, $scope);
        $links = $this->links($clusterId, $scope);

        return $this->mapCluster(Row::toArray($row), $devices, $links);
    }

    public function devices(string $clusterId, GraphScope $scope): array
    {
        $table = $this->config->tables()->deviceClusterMembers;

        if (! Schema::hasTable($table)) {
            return [];
        }

        $rows = DB::table($table)
            ->where('cluster_id', $clusterId)
            ->orderBy('device_id')
            ->offset(max(0, $scope->offset))
            ->limit(max(1, $scope->limit))
            ->get();

        $devices = [];

        foreach ($rows as $row) {
            $data = Row::toArray($row);

            $devices[] = new DeviceNode(
                id: Row::string($data, 'device_id'),
                fingerprint: Row::string($data, 'fingerprint'),
                model: Row::string($data, 'model'),
                os: Row::string($data, 'os'),
                accountCount: Row::int($data, 'account_count'),
                accounts: Row::stringList($data, 'accounts'),
                position: $this->coordinates($data),
            );
        }

        return $devices;
    }

    public function accounts(string $deviceId, GraphScope $scope): array
    {
        $table = $this->config->tables()->deviceClusterMembers;

        if (! Schema::hasTable($table)) {
            return [];
        }

        $row = DB::table($table)
            ->where('device_id', $deviceId)
            ->orderBy('cluster_id')
            ->first();

        if (! is_object($row)) {
            return [];
        }

        return Row::stringList(Row::toArray($row), 'accounts');
    }

    public function links(string $clusterId, GraphScope $scope): array
    {
        $table = $this->config->tables()->deviceLinks;

        if (! Schema::hasTable($table)) {
            return [];
        }

        $rows = DB::table($table)
            ->where('cluster_id', $clusterId)
            ->orderBy('device_a')
            ->orderBy('device_b')
            ->offset(max(0, $scope->offset))
            ->limit(max(1, $scope->limit))
            ->get();

        $links = [];

        foreach ($rows as $row) {
            $data = Row::toArray($row);

            $links[] = new DeviceLink(
                deviceA: Row::string($data, 'device_a'),
                deviceB: Row::string($data, 'device_b'),
                weight: Row::int($data, 'weight'),
            );
        }

        return $links;
    }

    public function revision(): string
    {
        $tables = $this->config->tables();

        $parts = [
            $this->tableRevision($tables->deviceClusters),
            $this->tableRevision($tables->deviceClusterMembers),
            $this->tableRevision($tables->deviceLinks),
        ];

        return md5(implode('|', $parts));
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @param  list<DeviceNode>  $devices
     * @param  list<DeviceLink>  $links
     */
    private function mapCluster(array $data, array $devices = [], array $links = []): DeviceCluster
    {
        return new DeviceCluster(
            id: Row::string($data, 'id'),
            rank: Row::int($data, 'rank'),
            deviceCount: Row::int($data, 'device_count'),
            accountCount: Row::int($data, 'account_count'),
            sharedAccountCount: Row::int($data, 'shared_account_count'),
            duplicateNameCount: Row::int($data, 'duplicate_name_count'),
            severity: Row::string($data, 'severity', 'low'),
            devices: $devices,
            links: $links,
            center: $this->center($devices),
        );
    }

    /**
     * @param  list<DeviceNode>  $devices
     */
    private function center(array $devices): ?Coordinates
    {
        $count = 0;
        $x = 0.0;
        $y = 0.0;
        $z = 0.0;

        foreach ($devices as $device) {
            if (! $device->position instanceof Coordinates) {
                continue;
            }

            $count++;
            $x += $device->position->x;
            $y += $device->position->y;
            $z += $device->position->z;
        }

        if ($count === 0) {
            return null;
        }

        return new Coordinates($x / $count, $y / $count, $z / $count);
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private function coordinates(array $data): ?Coordinates
    {
        $x = Row::float($data, 'x');
        $y = Row::float($data, 'y');
        $z = Row::float($data, 'z');

        if ($x === null || $y === null || $z === null) {
            return null;
        }

        return new Coordinates($x, $y, $z);
    }

    private function tableRevision(string $table): string
    {
        if (! Schema::hasTable($table)) {
            return 'missing';
        }

        $max = DB::table($table)->max('updated_at');

        return is_scalar($max) ? (string) $max : 'null';
    }
}
