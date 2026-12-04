<?php

declare(strict_types=1);

namespace Helm\Simulation\Memory;

use Closure;
use Helm\StellarWP\Models\Model;

/** Restore stored collections, allocation counters, and model references held by callers. */
trait RestoresTransactionState
{
    /** @return array<string, mixed> */
    abstract protected function transactionState(): array;

    /** @param array<string, mixed> $state */
    abstract protected function restoreTransactionState(array $state): void;

    public function checkpoint(): Closure
    {
        $state = $this->transactionState();
        $models = [];
        $capture = static function (mixed $value) use (&$capture, &$models): void {
            if ($value instanceof Model) {
                $models[] = [$value, $value->getOriginal(), $value->toArray()];
            } elseif (is_array($value)) {
                foreach ($value as $child) {
                    $capture($child);
                }
            }
        };
        $capture($state);
        return function () use ($state, $models): void {
            foreach ($models as [$model, $original, $attributes]) {
                // Models expose readonly identity properties: only write changed attributes.
                foreach ($original as $key => $value) {
                    if ($model->getAttribute($key) !== $value) {
                        $model->setAttribute($key, $value);
                    }
                }
                $model->syncOriginal();
                foreach ($attributes as $key => $value) {
                    if ($model->getAttribute($key) !== $value) {
                        $model->setAttribute($key, $value);
                    }
                }
            }
            $this->restoreTransactionState($state);
        };
    }
}
