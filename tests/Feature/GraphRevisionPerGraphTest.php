<?php

declare(strict_types=1);

use SolutionForest\FilamentNetworkExplorer\Contracts\GraphRevision;

it('tracks revisions per graph and bumps only the requested graph', function (): void {
    $revision = app(GraphRevision::class);

    $referrals = $revision->forGraph('referrals', 'referral_stats');
    $shared = $revision->forGraph('shared-attributes', 'referral_stats');

    $revision->bump('referrals');

    expect($revision->forGraph('referrals', 'referral_stats'))->not->toBe($referrals)
        ->and($revision->forGraph('shared-attributes', 'referral_stats'))->toBe($shared);
});

it('invalidates every graph revision with a global bump', function (): void {
    $revision = app(GraphRevision::class);

    $first = $revision->forGraph('referrals', 'referral_stats');
    $second = $revision->forGraph('shared-attributes', 'referral_stats');

    $revision->bump();

    expect($revision->forGraph('referrals', 'referral_stats'))->not->toBe($first)
        ->and($revision->forGraph('shared-attributes', 'referral_stats'))->not->toBe($second);
});
