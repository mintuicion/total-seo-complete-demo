<?php
namespace TotalSEO\Modules\Robots;

use TotalSEO\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Virtual robots.txt: always reflects the current settings, no file writes.
 */
final class Robots {

	/** User-agent => label. Shown as switches in the admin. */
	public static function ai_bots(): array {
		return array(
			'GPTBot'              => 'OpenAI GPTBot (training)',
			'OAI-SearchBot'       => 'OpenAI OAI-SearchBot (ChatGPT search)',
			'ChatGPT-User'        => 'OpenAI ChatGPT-User',
			'ClaudeBot'           => 'Anthropic ClaudeBot',
			'PerplexityBot'       => 'PerplexityBot',
			'Google-Extended'     => 'Google-Extended (Gemini training)',
			'Applebot-Extended'   => 'Applebot-Extended',
			'CCBot'               => 'Common Crawl CCBot',
			'Bytespider'          => 'ByteDance Bytespider',
			'meta-externalagent'  => 'Meta-ExternalAgent',
		);
	}

	public static function physical_file_exists(): bool {
		return file_exists( ABSPATH . 'robots.txt' );
	}

	public function register(): void {
		add_filter( 'robots_txt', array( $this, 'filter' ), 20, 2 );
	}

	public function filter( string $output, $public ): string {
		if ( ! $public ) {
			return $output; // "Discourage search engines" is on: keep core output.
		}

		$known   = self::ai_bots();
		$blocked = array_intersect( (array) Settings::get( 'robots_block_ai' ), array_keys( $known ) );
		foreach ( $blocked as $agent ) {
			$output .= "\nUser-agent: {$agent}\nDisallow: /\n";
		}

		$custom = trim( (string) Settings::get( 'robots_custom' ) );
		if ( '' !== $custom ) {
			$output .= "\n" . $custom . "\n";
		}

		if ( Settings::module_enabled( 'sitemap' ) ) {
			$output .= "\nSitemap: " . esc_url_raw( home_url( '/sitemap.xml' ) ) . "\n";
		}
		return $output;
	}
}
