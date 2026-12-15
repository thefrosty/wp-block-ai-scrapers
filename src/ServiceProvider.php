<?php

declare(strict_types=1);

namespace TheFrosty\WpBlockAiScrapers;

use TheFrosty\WpUtilities\Plugin\DefaultServiceProvider;
use function dirname;

/**
 * Class ServiceProvider
 * Registers wp-utilities' default request & view entries, with the plugin's views added to the shared View.
 * @package TheFrosty\WpBlockAiScrapers
 */
class ServiceProvider extends DefaultServiceProvider
{

    /**
     * Directories the shared View loads templates from.
     * @return string[]
     */
    protected function getViewPaths(): array
    {
        return [dirname(__DIR__) . '/resources/views/'];
    }
}
