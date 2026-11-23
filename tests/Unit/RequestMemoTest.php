<?php

declare(strict_types=1);

use SolutionForest\FilamentNetworkExplorer\Support\RequestMemo;

it('remembers values until the next request', function (): void {
    $calls = 0;
    $resolve = function () use (&$calls): int {
        return ++$calls;
    };

    expect(RequestMemo::current()->remember('a', $resolve))->toBe(1)
        ->and(RequestMemo::current()->remember('a', $resolve))->toBe(1);

    RequestMemo::current()->put('b', null);
    expect(RequestMemo::current()->has('b'))->toBeTrue();

    RequestMemo::current()->forget('a');
    expect(RequestMemo::current()->has('a'))->toBeFalse()->and(RequestMemo::current()->has('b'))->toBeTrue();

    app()->forgetScopedInstances();

    expect(RequestMemo::current()->has('b'))->toBeFalse()
        ->and(RequestMemo::current()->remember('a', $resolve))->toBe(2);
});
