<?php

declare(strict_types=1);

namespace TheFrosty\WpBlockAiScrapers\Http;

/**
 * Interface Agents
 * @package TheFrosty\WpBlockAiScrapers\Http
 */
interface Agents
{

    /**
     * Update Remote Cache.
     * @return void
     */
    public function updateCache(): void;

    /**
     * Get the Agent names from cache.
     * @return string[]
     */
    public function getAgents(): array;
}
