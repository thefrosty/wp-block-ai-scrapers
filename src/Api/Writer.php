<?php

declare(strict_types=1);

namespace TheFrosty\WpBlockAiScrapers\Api;

use TheFrosty\WpBlockAiScrapers\Http\AiRobotsTxt;
use TheFrosty\WpUtilities\Plugin\AbstractHookProvider;
use TheFrosty\WpUtilities\Plugin\HttpFoundationRequestInterface;
use TheFrosty\WpUtilities\Plugin\HttpFoundationRequestTrait;
use Throwable;
use function add_query_arg;
use function admin_url;
use function array_column;
use function array_map;
use function count;
use function current_user_can;
use function esc_url;
use function implode;
use function in_array;
use function is_array;
use function is_string;
use function ltrim;
use function preg_quote;
use function preg_split;
use function rtrim;
use function sprintf;
use function wp_nonce_url;
use function wp_unslash;
use function wp_verify_nonce;
use const PHP_EOL;

/**
 * Class Writer
 * @package TheFrosty\WpBlockAiScrapers\Api
 */
abstract class Writer extends AbstractHookProvider implements HttpFoundationRequestInterface
{

    use Filesystem, HttpFoundationRequestTrait;

    final public const ACTION = 'write_ai_scrapers';
    final protected const NONCE_ACTION = 'wpBlockAiScrapers';
    final protected const NONCE_KEY = '_wpAiNonce';

    /**
     * Build a nonce action URL.
     * @param File $file
     * @return string
     */
    public static function getActionUrl(File $file): string
    {
        return esc_url(
            wp_nonce_url(
                add_query_arg(['action' => self::ACTION, 'file' => $file->value], admin_url('admin.php')),
                self::NONCE_ACTION,
                self::NONCE_KEY
            )
        );
    }

    /**
     * Add class hooks.
     * @return void
     */
    public function addHooks(): void
    {
        $this->addAction('admin_action_' . self::ACTION, [$this, 'build']);
    }

    /**
     * Return the HTML agents content.
     * @return string|null
     */
    public function retrieveContent(): ?string
    {
        $results = $this->buildResults();

        if (!$results) {
            return null;
        }

        return $this->buildContent($results);
    }

    /**
     * Builds the HTML agents content and write to filesystem.
     * @return never
     */
    protected function build(): never
    {
        $query = $this->getRequest()->query;
        $referer = !wp_get_referer() ? admin_url('plugins.php') : wp_get_referer();
        if (!current_user_can('activate_plugins') || !$this->verifyNonce()) {
            wp_safe_redirect(add_query_arg('success', 'false', $referer));
            exit;
        }

        $_file = wp_unslash($query->get('file'));
        $enum = !is_string($_file) ? null : File::tryFrom($_file);
        if ($enum) {
            $results = $this->getResults($this->path($enum));
            // The Nginx config can't be written from WordPress.
            $class = match ($enum) {
                File::_HTACCESS => new Htaccess(),
                File::NGINX => null,
                File::ROBOTS_TXT => new RobotsTxt(),
            };
            if ($results && $class) {
                try {
                    $class->write($results, $enum);
                    $location = add_query_arg('success', $enum->value, $referer);
                } catch (Throwable) {
                    // Writing failed: redirect back without a success flag.
                }
            }
        }

        wp_safe_redirect($location ?? $referer);
        exit;
    }

    /**
     * Build the contents from results.
     * @param array $results
     * @return string
     */
    abstract protected function buildContent(array $results): string;

    /**
     * Replace the existing rules in the contents, keeping a blank line between them and the surrounding content.
     * @param string $contents
     * @param string $rules
     * @return string
     */
    protected function replaceRules(string $contents, string $rules): string
    {
        $regex = sprintf('/%s.*?%s/s', AiRobotsTxt::BEGIN_STRING, AiRobotsTxt::END_STRING);
        $parts = preg_split($regex, $contents, 2);

        // Leave the contents alone if the closing marker is missing.
        if (!is_array($parts) || count($parts) !== 2) {
            return $contents;
        }

        return $this->joinRules($parts[0], $rules, $parts[1]);
    }

    /**
     * Join the rules with the content before and after them, separated by a blank line.
     * @param string $before
     * @param string $rules
     * @param string $after
     * @return string
     */
    protected function joinRules(string $before, string $rules, string $after): string
    {
        $before = rtrim($before, "\r\n");
        $after = ltrim($after, "\r\n");

        return ($before === '' ? '' : $before . PHP_EOL . PHP_EOL) .
            $rules . PHP_EOL .
            ($after === '' ? '' : PHP_EOL . $after);
    }

    /**
     * Return the results from file type.
     * @param string $file
     * @return array|null
     */
    protected function getResults(string $file): ?array
    {
        if (!$this->exists($file)) {
            if ($this->touch($file) === false) {
                return null;
            }
        }

        if (!$this->isReadable($file) || !$this->isWritable($file)) {
            return null;
        }

        return $this->buildResults();
    }

    /**
     * Build the results from the AI agents list.
     * @return array|null
     */
    protected function buildResults(): ?array
    {
        $agents = (new AiRobotsTxt())->getAgents();

        return !$agents ? null : $agents;
    }

    /**
     * Build the regex pattern that matches any of the agents as a whole word.
     * @param array $results
     * @return string
     */
    protected function buildPattern(array $results): string
    {
        $agents = array_map(static fn(string $agent): string => preg_quote($agent), $results);

        return sprintf('\\b(%s)\\b', implode('|', $agents));
    }

    /**
     * Get file path.
     * @param File $file
     * @return string
     */
    protected function path(File $file): string
    {
        return sprintf('%s/%s', untrailingslashit(get_home_path()), $file->value);
    }

    /**
     * Verify nonce.
     * @return bool
     */
    protected function verifyNonce(): bool
    {
        $query = $this->getRequest()->query;

        return ($query->has('action') && $query->get('action') === self::ACTION) &&
            ($query->has('file') && in_array($query->get('file'), array_column(File::cases(), 'value'), true)) &&
            $query->has(self::NONCE_KEY) &&
            wp_verify_nonce($query->get(self::NONCE_KEY), self::NONCE_ACTION) !== false;
    }

    /**
     * Write results to file.
     * @param array $results
     * @param File|null $enum
     * @return void
     */
    abstract protected function write(array $results, ?File $enum): void;
}
