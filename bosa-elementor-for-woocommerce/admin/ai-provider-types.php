<?php
/**
 * AI provider type definitions for the "AI Integration" settings tab.
 *
 * Kept as a plain, filterable data list (same convention as the widget/module
 * arrays in page-settings.php) so a 6th provider can be added later without
 * touching the tab markup, the AJAX handler, or the JS.
 *
 * @package BosaMiller\Admin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Return the list of selectable AI provider types, keyed by a stable slug.
 *
 * `help_html` is shown under the API Key field for whichever provider is
 * selected; it intentionally allows a plain `<a>` tag (rendered via
 * wp_kses_post()), so keep it to a single short sentence with one link.
 *
 * @return array<string, array{label: string, help_html: string}>
 */
function bew_get_ai_provider_types() {
	$types = [
		// Only the providers WordPress core supports: Google, OpenAI and
		// Anthropic (since 2.1.4). Google first, as it has a no-card free tier.
		'google' => [
			'label'     => __( 'Google', 'bosa-elementor-for-woocommerce' ),
			'help_html' => sprintf(
				/* translators: %s: link to Google AI Studio */
				__( 'Free to use, no card required (Gemini Flash models, rate-limited). You can get your API Keys in your %s.', 'bosa-elementor-for-woocommerce' ),
				'<a href="https://aistudio.google.com/apikey" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Google AI Studio ↗', 'bosa-elementor-for-woocommerce' ) . '</a>'
			),
		],
		'openai' => [
			'label'     => __( 'OpenAI', 'bosa-elementor-for-woocommerce' ),
			'help_html' => sprintf(
				/* translators: %s: link to the OpenAI API keys page */
				__( 'No free API tier -- a ChatGPT Plus subscription does not cover this. But you will use the same API balance you already pay for -- BEW AI never adds an extra charge on top. You can get your API Keys in your %s.', 'bosa-elementor-for-woocommerce' ),
				'<a href="https://platform.openai.com/api-keys" target="_blank" rel="noopener noreferrer">' . esc_html__( 'OpenAI Account ↗', 'bosa-elementor-for-woocommerce' ) . '</a>'
			),
		],
		'anthropic' => [
			'label'     => __( 'Anthropic', 'bosa-elementor-for-woocommerce' ),
			'help_html' => sprintf(
				/* translators: %s: link to the Anthropic API keys page */
				__( 'No free API tier -- a Claude Pro subscription does not cover this. But you will use the same API balance you already pay for -- BEW AI never adds an extra charge on top. You can get your API Keys in your %s.', 'bosa-elementor-for-woocommerce' ),
				'<a href="https://console.anthropic.com/settings/keys" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Anthropic Account ↗', 'bosa-elementor-for-woocommerce' ) . '</a>'
			),
		],
	];

	/**
	 * Filter the list of selectable AI provider types.
	 *
	 * @param array<string, array{label: string, help_html: string}> $types
	 */
	return apply_filters( 'bew_ai_provider_types', $types );
}

/**
 * Pull the provider's own error detail out of its response body, when
 * present, so the user (and whoever's debugging) sees the real reason
 * instead of a bare status code. Every provider used here (OpenAI, and --
 * as far as could be confirmed -- Anthropic and Google) nests it the same way: {"error": {"message": "..."}}. Returned in full --
 * the UI collapses long text behind a "Show more" toggle rather than this
 * function cutting it off, so nothing is ever lost.
 *
 * @param array|null $body Decoded JSON response body, if any.
 * @return string Empty string if no detail could be found.
 */
function bew_ai_provider_error_detail( $body ) {
	if ( ! is_array( $body ) ) {
		return '';
	}

	if ( ! empty( $body['error']['message'] ) && is_string( $body['error']['message'] ) ) {
		return trim( $body['error']['message'] );
	}

	if ( ! empty( $body['message'] ) && is_string( $body['message'] ) ) {
		return trim( $body['message'] );
	}

	return '';
}

/**
 * A specific, accurate message for a non-200 provider response, shared by
 * every fetch/generate call across all providers. 429 in particular is NOT
 * a key problem -- it means the key is valid but rate-limited/out of quota,
 * so telling the user to "check your API key" for that code is misleading.
 *
 * @param int        $code HTTP status code.
 * @param array|null $body Decoded JSON response body, if available -- its
 *                         own error detail (when present) is appended so the
 *                         real cause is visible, not just the status code.
 * @return string
 */
function bew_ai_http_error_message( $code, $body = null ) {
	$code   = (int) $code;
	$detail = bew_ai_provider_error_detail( $body );

	if ( 429 === $code ) {
		$base = __( 'Rate limit or quota reached for this API key. Wait a moment and try again, or check your usage on the provider\'s dashboard.', 'bosa-elementor-for-woocommerce' );
	} elseif ( in_array( $code, [ 401, 403 ], true ) ) {
		$base = __( 'This API key was rejected. Check that it\'s correct and still active on the provider\'s dashboard.', 'bosa-elementor-for-woocommerce' );
	} elseif ( $code >= 500 ) {
		$base = __( 'The provider is having issues right now. Please try again shortly.', 'bosa-elementor-for-woocommerce' );
	} else {
		$base = sprintf(
			/* translators: %d: HTTP status code */
			__( 'Provider returned HTTP %d.', 'bosa-elementor-for-woocommerce' ),
			$code
		);
	}

	return $detail ? $base . ' ' . $detail : $base;
}

/**
 * Whether a provider type is still offered (see bew_get_ai_provider_types()).
 *
 * Since 2.1.4 only Google, OpenAI and Anthropic are offered. Connections
 * saved earlier for a removed provider (OpenRouter, Mistral, Replicate, xAI,
 * Perplexity, Groq) stay stored, so the user can see and delete them in
 * Settings, but they are no longer used anywhere.
 *
 * @param string $type Provider type key.
 * @return bool
 */
function bosa_ewc_ai_is_supported_provider_type( $type ) {
	$types = bew_get_ai_provider_types();
	return is_string( $type ) && '' !== $type && isset( $types[ $type ] );
}

/**
 * Saved connections whose provider type is still offered.
 *
 * @return array[]
 */
function bosa_ewc_get_supported_ai_providers() {
	$providers = BEW_Plugin_Settings::get( 'ai_providers', [] );

	return array_values( array_filter( (array) $providers, function ( $p ) {
		return is_array( $p ) && ! empty( $p['type'] ) && bosa_ewc_ai_is_supported_provider_type( $p['type'] );
	} ) );
}

/**
 * Keep BEW Pro's image generation in step with the offered providers: only
 * types BEW offers (Google, OpenAI, Anthropic) are used for images; Replicate
 * and Pollinations.ai are not.
 *
 * @param string[] $types Image-capable provider types.
 * @return string[]
 */
function bosa_ewc_ai_filter_image_capable_types( $types ) {
	return array_values( array_filter( (array) $types, function ( $type ) {
		return bosa_ewc_ai_is_supported_provider_type( $type );
	} ) );
}
add_filter( 'bew_ai_image_capable_provider_types', 'bosa_ewc_ai_filter_image_capable_types' );

/**
 * @return bool Whether at least one usable AI provider is connected.
 */
function bew_has_connected_ai_provider() {
	return ! empty( bosa_ewc_get_supported_ai_providers() );
}

/**
 * @param array $providers
 * @return bool Whether any entry in the list is already marked default.
 */
function bew_ai_providers_has_default( $providers ) {
	foreach ( (array) $providers as $p ) {
		if ( ! empty( $p['is_default'] ) ) {
			return true;
		}
	}
	return false;
}

/**
 * The provider used for generation when a request doesn't specify one:
 * whichever entry is marked default, falling back to the first connected
 * entry if none is marked (e.g. the marked one was deleted).
 *
 * @return array|null
 */
function bew_get_default_ai_provider() {
	// Only offered providers: a default saved for a removed provider falls
	// back to the first offered connection.
	$providers = bosa_ewc_get_supported_ai_providers();

	foreach ( $providers as $p ) {
		if ( ! empty( $p['is_default'] ) ) {
			return $p;
		}
	}

	return $providers ? $providers[0] : null;
}
