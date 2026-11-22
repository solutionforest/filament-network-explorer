<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use SolutionForest\FilamentNetworkExplorer\Database\Seeders\DemoGraphSeeder;
use SolutionForest\FilamentNetworkExplorer\Support\ClientIdCodec;
use SolutionForest\FilamentNetworkExplorer\Support\Text;
use SolutionForest\FilamentNetworkExplorer\Tests\Fixtures\User;
use SolutionForest\FilamentNetworkExplorer\Widgets\ReferralNetworkExplorerWidget;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    app(DemoGraphSeeder::class)->run();
    $this->actingAs(new User);
});

it('has a translation for every key the frontend uses', function (): void {
    $root = dirname(__DIR__, 2).'/resources/js';
    $files = [...glob($root.'/lib/*.js'), ...glob($root.'/lib/explorers/*.js')];
    $known = Arr::dot(Text::block('frontend'));
    $groups = implode('|', array_filter(array_keys(Text::block('frontend')), fn (string $key): bool => is_array(Text::block('frontend')[$key])));
    $used = [];

    foreach ($files as $file) {
        $source = (string) file_get_contents($file);

        preg_match_all("/'((?:{$groups})\.[a-z_0-9]+)'/", $source, $dotted);
        preg_match_all("/\bt\('([a-z_0-9.]+)'/", $source, $called);

        array_push($used, ...$dotted[1], ...$called[1]);
    }

    expect($used)->not->toBeEmpty()
        ->and(array_values(array_diff(array_unique($used), array_keys($known))))->toBe([]);
});

it('passes the wording to the browser', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    expect(Arr::get((new ReferralNetworkExplorerWidget)->getRendererConfiguration(), 'translations.actions.back'))->toBe('Back');
});

it('keeps English for lines a locale has not translated', function (): void {
    app('translator')->addLines(['network-explorer.frontend.actions.back' => '返回'], 'zh_HK', 'filament-network-explorer');
    app()->setLocale('zh_HK');

    expect(Arr::get(Text::block('frontend'), 'actions.back'))->toBe('返回')
        ->and(Arr::get(Text::block('frontend'), 'actions.open'))->toBe('Open');
});

it('labels every client handle without revealing the id', function (): void {
    $codec = app(ClientIdCodec::class);
    $response = $this->getJson('/client/network-explorer/overview')->assertOk();

    expect($response->json('labels'))
        ->toHaveKey($codec->handle('demo-network-1'), $codec->label('demo-network-1'))
        ->and($response->getContent())->not->toContain('demo-user-1')->not->toContain('demo-network-1');
});

it('sends no labels to an admin panel', function (): void {
    $this->getJson('/admin/network-explorer/overview')->assertOk()->assertJsonMissingPath('labels');
});
