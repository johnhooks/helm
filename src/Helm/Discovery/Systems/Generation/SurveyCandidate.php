<?php

declare(strict_types=1);

namespace Helm\Discovery\Systems\Generation;

use DateTimeImmutable;
use Helm\Discovery\Systems\DiscoveryKind;
use Helm\Discovery\Systems\Observation;
use Helm\Generation\Generated\AsteroidBelt;
use Helm\Generation\Generated\Planet;

/**
 * A structural body in survey order.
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
     */
    public function toObservation(DateTimeImmutable $discoveredAt): Observation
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

        return new Observation(
            key: $this->key,
            kind: $body instanceof Planet ? DiscoveryKind::Planet : DiscoveryKind::Belt,
            label: $this->label,
            details: $details,
            discoveredAt: $discoveredAt,
        );
    }
}
