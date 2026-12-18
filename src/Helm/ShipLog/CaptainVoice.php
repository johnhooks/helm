<?php

declare(strict_types=1);

namespace Helm\ShipLog;

use WP_User;

enum CaptainVoice: string
{
    case Neutral = 'neutral';
    case Grump = 'grump';
    case Hero = 'hero';
    case Scientist = 'scientist';

    private const KEY = '_helm_captain_voice';

    public function label(): string
    {
        return match ($this) {
            self::Neutral => __('Neutral', 'helm'),
            self::Grump => __('Grump', 'helm'),
            self::Hero => __('Hero', 'helm'),
            self::Scientist => __('Scientist', 'helm'),
        };
    }

    public static function forPilot(int $pilot): self
    {
        return self::tryFrom((string) get_user_meta($pilot, self::KEY, true)) ?? self::Neutral;
    }

    public static function profile(WP_User $pilot): void
    {
        $voice = self::forPilot($pilot->ID);
        $narrator = new ProceduralNarrator();
        ?>
        <h2><?php esc_html_e('Helm', 'helm'); ?></h2>
        <fieldset id="helm-captain">
            <legend><strong><?php esc_html_e('Captain voice', 'helm'); ?></strong></legend>
            <p class="description"><?php esc_html_e('Choose how your captain describes unusual events in public logs. This applies to future departures.', 'helm'); ?></p>
            <?php wp_nonce_field('helm_captain', 'helm_captain_nonce', false); ?>
            <?php foreach (self::cases() as $option) : ?>
                <p><label>
                    <input type="radio" name="helm_captain" value="<?php echo esc_attr($option->value); ?>" <?php checked($option->value, $voice->value); ?>>
                    <strong><?php echo esc_html($option->label()); ?></strong>
                    &mdash; <?php echo esc_html($narrator->narrate(new VisitFacts(attempts: 3, powerStops: 2, voice: $option->value, passages: 1))); ?>
                </label></p>
            <?php endforeach; ?>
        </fieldset>
        <?php
    }

    public static function save(int $pilot): void
    {
        $nonce = isset($_POST['helm_captain_nonce']) ? sanitize_text_field(wp_unslash($_POST['helm_captain_nonce'])) : '';
        $value = isset($_POST['helm_captain']) ? sanitize_text_field(wp_unslash($_POST['helm_captain'])) : '';
        if (
            $pilot !== get_current_user_id() || !current_user_can('edit_user', $pilot)
            || !wp_verify_nonce($nonce, 'helm_captain')
            || self::tryFrom($value) === null
        ) {
            return;
        }
        update_user_meta($pilot, self::KEY, $value);
    }
}
