<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Commands;

use Illuminate\Console\Command;
use SolutionForest\FilamentNetworkExplorer\Database\Seeders\DemoGraphSeeder;

final class ImportDemoGraphCommand extends Command
{
    protected $signature = 'network-explorer:import-demo
        {--path= : Optional path to a JSON demo dataset}';

    protected $description = 'Seed the network explorer read-model tables with demo data';

    public function __construct(private readonly DemoGraphSeeder $seeder)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $path = $this->option('path');

        if (is_string($path) && $path !== '') {
            $this->components->warn(
                'Custom JSON importers are not implemented yet; falling back to the bundled demo dataset.',
            );
        }

        $this->components->task('Importing demo graph data', function (): void {
            $this->seeder->run();
        });

        $this->components->info('Demo graph data imported.');

        return self::SUCCESS;
    }
}
