<?php

declare(strict_types=1);

namespace TheFrosty\WpBlockAiScrapers\Http;

use TheFrosty\WpUtilities\Api\TransientsTrait;
use TheFrosty\WpUtilities\Api\WpRemote;
use WP_Http;
use function apply_filters;
use function array_filter;
use function array_keys;
use function array_map;
use function array_values;
use function is_array;
use function is_string;
use function json_decode;
use function method_exists;
use function preg_match;
use function time;
use function wp_remote_retrieve_body;
use function wp_remote_retrieve_response_code;
use const DAY_IN_SECONDS;
use const MONTH_IN_SECONDS;

/**
 * Class AiRobotsTxt
 * @package TheFrosty\WpBlockAiScrapers\Http
 * @see https://github.com/ai-robots-txt/ai.robots.txt
 */
class AiRobotsTxt implements Agents
{

    use TransientsTrait, WpRemote;

    final public const AGENTS_URL = 'https://raw.githubusercontent.com/ai-robots-txt/ai.robots.txt/main/robots.json';
    final public const BEGIN_STRING = '# BEGIN Block AI Scrapers';
    final public const END_STRING = '# END Block AI Scrapers';
    private const AGENT_PATTERN = '/\A[a-z0-9][a-z0-9 ._\/-]*\z/i';
    private const EXPIRATION = MONTH_IN_SECONDS;
    private const PREFIX = '_ai_scrapers_';

    /**
     * Update the Agents transient cache.
     * @param bool $force
     * @return void
     */
    public function updateCache(bool $force = false): void
    {
        $key = $this->getKey();
        $timeout = !method_exists($this, 'getTransientTimeout') ? null : $this->getTransientTimeout($key);
        // The timeout is when the list expires, so this is true once it was saved more than a day ago (or never).
        $is_old = !$timeout || $timeout - self::EXPIRATION < time() - DAY_IN_SECONDS;
        $this->getAgents($force || $is_old);
    }

    /**
     * Get the Agent names from cache.
     * @param bool $force
     * @return string[]
     */
    public function getAgents(bool $force = false): array
    {
        $key = $this->getKey();
        $agents = $this->getTransient($key);
        if ($force || !is_array($agents) || !$agents) {
            $fetched = $this->fetchAgents();
            // Don't cache a failed request, and keep using the list we have.
            if ($fetched) {
                $agents = $fetched;
                $this->setTransient($key, $agents, self::EXPIRATION);
            }
        }

        // Filtered names are validated too, since they're written to server config files.
        return $this->validate((array)apply_filters('wp_block_ai_scrapers_agents', is_array($agents) ? $agents : []));
    }

    /**
     * Get the transient key.
     * @return string
     */
    public function getKey(): string
    {
        return $this->getTransientKey(self::AGENTS_URL, self::PREFIX);
    }

    /**
     * Fetch the Agent names from the remote list.
     * @return string[]
     */
    protected function fetchAgents(): array
    {
        $response = $this->wpRemoteGet(self::AGENTS_URL);
        if (wp_remote_retrieve_response_code($response) !== WP_Http::OK) {
            return [];
        }

        $agents = json_decode(wp_remote_retrieve_body($response), true);

        // PHP turns numeric keys into integers.
        return !is_array($agents) ? [] : $this->validate(array_map('strval', array_keys($agents)));
    }

    /**
     * Keep only the names that are safe to write to a server config file.
     * This also drops policy tokens that aren't user agents, like "__usage_ai-training".
     * @param array $agents
     * @return string[]
     */
    private function validate(array $agents): array
    {
        return array_values(
            array_filter(
                $agents,
                static fn(mixed $agent): bool => is_string($agent) && preg_match(self::AGENT_PATTERN, $agent) === 1
            )
        );
    }
}
