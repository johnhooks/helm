<?php

declare(strict_types=1);

namespace Helm\Discovery\Systems\Generation;

use Helm\Discovery\Systems\Contracts\DiscoveryRepository;
use Helm\Generation\Generated\AsteroidBelt;
use Helm\Generation\Generated\Planet;

/**
 * A structural body in survey order.
 *
 * @phpstan-import-type Observation from DiscoveryRepository
 */
final readonly class SurveyCandidate
{
    public function __construct(
        public string $key,
        public string $label,
        public Planet|AsteroidBelt $body,
        public int $surveyIndex,
    ) {
    }

    /**
     * Only structural facts are visible after a survey.
     *
     * @return Observation
     */
    public function toObservation(): array
    {
        $body = $this->body;
        if ($body instanceof Planet) {
            $details = ['type' => $body->type->value, 'orbit_au' => $body->orbitAu];
            if ($body->ringed || $body->type->alwaysRinged()) {
                $details['ringed'] = 1;
            }
        } else {
            $details = [
                'type' => $body->type->value,
                'inner_au' => $body->innerAu,
                'outer_au' => $body->outerAu,
            ];
        }

        return [
            'key' => $this->key,
            'kind' => $body instanceof Planet ? 'planet' : 'belt',
            'label' => $this->label,
            'details' => $details,
        ];
    }
}
