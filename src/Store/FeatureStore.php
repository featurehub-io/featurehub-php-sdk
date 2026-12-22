<?php

declare(strict_types=1);

namespace FeatureHub\Sdk\Store;

/**
 * Somewhere features are kept outside PHP. The provider only ever reads from it: something else (another FeatureHub
 * SDK, or the state service) keeps it up to date.
 *
 * Either method may throw: the provider logs it and carries on with the features it has.
 */
interface FeatureStore
{
    /**
     * The sha of the features held, or null if there are none. The provider calls this to find out cheaply whether
     * the features have changed since it loaded them.
     */
    public function sha(StoreTarget $target): ?string;

    /**
     * The features held, or null if there are none.
     */
    public function load(StoreTarget $target): ?StoredFeatures;
}
