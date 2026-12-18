<?php

declare(strict_types=1);

namespace Helm\ShipLog;

use Helm\lucatume\DI52\ServiceProvider;
use Helm\PostTypes\PostTypeRegistry;
use Helm\ShipLog\Contracts\Narrator;
use Helm\ShipLog\Contracts\VisitRepository;

final class Provider extends ServiceProvider
{
    public function register(): void
    {
        $this->container->singleton(Narrator::class, ProceduralNarrator::class);
        $this->container->singleton(VisitRepository::class, CommentVisitRepository::class);
    }

    public function boot(): void
    {
        add_filter('post_comments_feed_link', [$this, 'starFeed']);
        add_action(DepartureLog::HOOK, $this->container->callback(Publisher::class, 'publish'));
        add_action('delete_comment', $this->container->callback(CommentVisitRepository::class, 'removing'));
        add_filter('helm_visit_details', $this->container->callback(CommentVisitRepository::class, 'details'), 10, 2);
        add_action('show_user_profile', [CaptainVoice::class, 'profile']);
        add_action('personal_options_update', [CaptainVoice::class, 'save']);
    }

    /** WordPress uses a post ID alone for plain feeds. Stars have no rewrite rules. */
    public function starFeed(string $url): string
    {
        wp_parse_str((string) wp_parse_url($url, PHP_URL_QUERY), $query);
        $type = PostTypeRegistry::POST_TYPE_STAR;
        if (isset($query['p']) && get_post_type((int) $query['p']) === $type) {
            return add_query_arg('post_type', $type, $url);
        }

        // Even on a pretty-permalink site, core appends /feed/ to the star's query value.
        if (isset($query[$type]) && preg_match('~^([^/]+)/feed(?:/([^/]+))?/?$~', $query[$type], $match)) {
            return add_query_arg([$type => $match[1], 'feed' => $match[2] ?? get_default_feed()], $url);
        }
        return $url;
    }
}
