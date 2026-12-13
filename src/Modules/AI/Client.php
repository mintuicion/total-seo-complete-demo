<?php
namespace TotalSEO\Modules\AI;

use TotalSEO\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Minimal text-generation client for several providers. Only used when the
 * AI module is on and a key is saved; the plugin works fully without it.
 */
final class Client {

	/**
	 * Provider => label, suggested model, base URL for OpenAI-compatible services ('' = own protocol or user-defined).
	 * Model names change often: the field stays editable and an empty field uses the suggestion.
	 */
	public const PROVIDERS = array(
		'claude'     => array( 'Claude (Anthropic)', 'claude-haiku-5-5', '' ),
		'openai'     => array( 'OpenAI (ChatGPT)', 'gpt-4o-mini', 'https://api.openai.com/v1' ),
		'gemini'     => array( 'Google Gemini', 'gemini-flash-latest', '' ),
		'mistral'    => array( 'Mistral AI', 'mistral-small-latest', 'https://api.mistral.ai/v1' ),
		'groq'       => array( 'Groq', 'llama-3.3-70b-versatile', 'https://api.groq.com/openai/v1' ),
		'deepseek'   => array( 'DeepSeek', 'deepseek-chat', 'https://api.deepseek.com/v1' ),
		'openrouter' => array( 'OpenRouter (hundreds of models)', 'openrouter/auto', 'https://openrouter.ai/api/v1' ),
		'xai'        => array( 'xAI (Grok)', '', 'https://api.x.ai/v1' ),
		'perplexity' => array( 'Perplexity', 'sonar', 'https://api.perplexity.ai' ),
		'together'   => array( 'Together AI', '', 'https://api.together.xyz/v1' ),
		'azure'      => array( 'Microsoft Azure OpenAI / Foundry', 'azure', '' ),
		'ollama'     => array( 'Ollama (your own server)', '', 'http://localhost:11434/v1' ),
		'lmstudio'   => array( 'LM Studio (your own computer)', '', 'http://localhost:1234/v1' ),
		'custom'     => array( 'Other OpenAI-compatible service', '', '' ),
	);

	/** Providers that can work without an API key (your own servers). */
	public const NO_KEY = array( 'ollama', 'lmstudio', 'custom' );

	/** Base URL (without /chat/completions) of an OpenAI-compatible provider. */
	public static function base_url( string $provider ): string {
		$preset = isset( self::PROVIDERS[ $provider ] ) ? self::PROVIDERS[ $provider ][2] : '';
		$custom = untrailingslashit( (string) Settings::get( 'ai_endpoint' ) );
		if ( in_array( $provider, array( 'custom', 'azure' ), true ) || ( '' !== $custom && in_array( $provider, array( 'ollama', 'lmstudio' ), true ) ) ) {
			return $custom;
		}
		return $preset;
	}

	/* ---------------------------------------------------------------- Key storage */

	public static function encrypt( string $plain ): string {
		if ( '' === $plain ) {
			return '';
		}
		if ( ! function_exists( 'openssl_encrypt' ) ) {
			return 'raw:' . base64_encode( $plain );
		}
		$key = hash( 'sha256', wp_salt( 'auth' ), true );
		$iv  = random_bytes( 16 );
		$enc = openssl_encrypt( $plain, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
		return 'enc:' . base64_encode( $iv . $enc );
	}

	public static function decrypt( string $stored ): string {
		if ( str_starts_with( $stored, 'raw:' ) ) {
			return (string) base64_decode( substr( $stored, 4 ), true );
		}
		if ( ! str_starts_with( $stored, 'enc:' ) || ! function_exists( 'openssl_decrypt' ) ) {
			return '';
		}
		$bin = base64_decode( substr( $stored, 4 ), true );
		if ( false === $bin || strlen( $bin ) < 17 ) {
			return '';
		}
		$key = hash( 'sha256', wp_salt( 'auth' ), true );
		$out = openssl_decrypt( substr( $bin, 16 ), 'aes-256-cbc', $key, OPENSSL_RAW_DATA, substr( $bin, 0, 16 ) );
		return false === $out ? '' : $out;
	}

	public static function ready(): bool {
		$p = (string) Settings::get( 'ai_provider' );
		if ( ! isset( self::PROVIDERS[ $p ] ) ) {
			return false;
		}
		return '' !== self::decrypt( (string) Settings::get( 'ai_key' ) ) || ( in_array( $p, self::NO_KEY, true ) && '' !== self::base_url( $p ) );
	}

	/* ---------------------------------------------------------------- Request */

	/** @return string|\WP_Error */
	/** @param array{mime:string,data:string}|null $image Optional image (base64) for providers that can see it. */
	public static function generate( string $system, string $prompt, int $max_tokens = 300, ?array $image = null, int $timeout = 45 ) {
		$provider = (string) Settings::get( 'ai_provider' );
		if ( ! isset( self::PROVIDERS[ $provider ] ) ) {
			return new \WP_Error( 'tseo_ai', __( 'Choose an AI provider first.', 'total-seo' ) );
		}
		$key   = self::decrypt( (string) Settings::get( 'ai_key' ) );
		$model = trim( (string) Settings::get( 'ai_model' ) ) ?: self::PROVIDERS[ $provider ][1];
		if ( '' === $model ) {
			return new \WP_Error( 'tseo_ai', __( 'Enter a model name.', 'total-seo' ) );
		}
		if ( '' === $key && ! in_array( $provider, self::NO_KEY, true ) ) {
			return new \WP_Error( 'tseo_ai', __( 'Save an API key first.', 'total-seo' ) );
		}

		$headers = array( 'Content-Type' => 'application/json' );
		if ( 'claude' === $provider ) {
			$url             = 'https://api.anthropic.com/v1/messages';
			$headers        += array( 'x-api-key' => $key, 'anthropic-version' => '2023-06-01' );
			$body            = array( 'model' => $model, 'max_tokens' => $max_tokens, 'system' => $system, 'messages' => array( array( 'role' => 'user', 'content' => $image ? array( array( 'type' => 'image', 'source' => array( 'type' => 'base64', 'media_type' => $image['mime'], 'data' => $image['data'] ) ), array( 'type' => 'text', 'text' => $prompt ) ) : $prompt ) ) );
		} elseif ( 'gemini' === $provider ) {
			$url      = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $model ) . ':generateContent';
			$headers += array( 'x-goog-api-key' => $key );
			$gparts   = array();
			if ( $image ) {
				$gparts[] = array( 'inline_data' => array( 'mime_type' => $image['mime'], 'data' => $image['data'] ) );
			}
			$gparts[] = array( 'text' => $prompt );
			$body     = array(
				'systemInstruction' => array( 'parts' => array( array( 'text' => $system ) ) ),
				'contents'          => array( array( 'role' => 'user', 'parts' => $gparts ) ),
				'generationConfig'  => array( 'maxOutputTokens' => $max_tokens ),
			);
		} else {
			$base = self::base_url( $provider );
			if ( '' === $base || ! wp_http_validate_url( $base ) ) {
				return new \WP_Error( 'tseo_ai', __( 'Enter a valid endpoint URL.', 'total-seo' ) );
			}
			$url = $base . '/chat/completions';
			if ( 'azure' === $provider ) {
				$headers['api-key'] = $key;
				if ( false === strpos( $url, 'api-version=' ) ) {
					$url .= '?api-version=2024-10-21';
				}
			} elseif ( '' !== $key ) {
				$headers['Authorization'] = 'Bearer ' . $key;
			}
			$body = array( 'model' => $model, 'max_tokens' => $max_tokens, 'messages' => array( array( 'role' => 'system', 'content' => $system ), array( 'role' => 'user', 'content' => $image ? array( array( 'type' => 'text', 'text' => $prompt ), array( 'type' => 'image_url', 'image_url' => array( 'url' => 'data:' . $image['mime'] . ';base64,' . $image['data'] ) ) ) : $prompt ) ) );
		}

		$res = wp_remote_post( $url, array( 'timeout' => $timeout, 'headers' => $headers, 'body' => wp_json_encode( $body ), 'reject_unsafe_urls' => ! in_array( $provider, array( 'custom', 'ollama', 'lmstudio' ), true ) ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( $code < 200 || $code >= 300 ) {
			$msg = is_array( $data ) ? ( $data['error']['message'] ?? ( is_string( $data['error'] ?? null ) ? $data['error'] : '' ) ) : '';
			/* translators: 1: HTTP status code, 2: message from the provider */
			return new \WP_Error( 'tseo_ai', sprintf( __( 'The provider returned an error (%1$d): %2$s', 'total-seo' ), $code, $msg ) );
		}
		$text = '';
		if ( 'claude' === $provider ) {
			$text = (string) ( $data['content'][0]['text'] ?? '' );
		} elseif ( 'gemini' === $provider ) {
			$text = (string) ( $data['candidates'][0]['content']['parts'][0]['text'] ?? '' );
		} else {
			$text = (string) ( $data['choices'][0]['message']['content'] ?? '' );
		}
		$text = trim( $text );
		return '' === $text ? new \WP_Error( 'tseo_ai', __( 'The provider returned an empty answer.', 'total-seo' ) ) : $text;
	}
}
