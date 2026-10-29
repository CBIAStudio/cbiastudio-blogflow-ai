<?php
/**
 * Canonical provider model, capability and pricing catalog.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

if ( ! function_exists( 'cbia_provider_model_catalog_version' ) ) {
	function cbia_provider_model_catalog_version(): string {
		return 'providers-2026-10-28-v1';
	}
}

if ( ! function_exists( 'cbia_provider_model_catalog' ) ) {
	function cbia_provider_model_catalog(): array {
		// $lifecycle: shutdown_date (Y-m-d, UTC) turns a deprecated model into retired on that date;
		// replacement is the same-provider model used at runtime once the model is retired.
		$text = static function ( $name, $status, $recommended, $default, $api_family, $reasoning, $levels, $temperature, $verbosity, $cache, $prices, $verified, $source, $group = 'current', $aliases = array(), $lifecycle = array() ) {
			return array(
				'display_name' => $name, 'capabilities' => array( 'text' ), 'status' => $status,
				'recommended' => (bool) $recommended, 'default' => (bool) $default, 'group' => $group,
				'api_family' => $api_family, 'supports_reasoning' => (bool) $reasoning,
				'reasoning_levels' => $levels, 'supports_temperature' => (bool) $temperature,
				'supports_verbosity' => (bool) $verbosity, 'supports_prompt_cache' => (bool) $cache,
				'supports_image_generation' => false, 'supported_sizes' => array(), 'supported_qualities' => array(),
				'pricing' => $prices, 'image_price_rules' => array(), 'verified_at' => $verified,
				'source_reference' => $source, 'legacy_aliases' => $aliases,
				'shutdown_date' => $lifecycle['shutdown_date'] ?? null, 'replacement' => (string) ( $lifecycle['replacement'] ?? '' ),
			);
		};
		$image = static function ( $name, $status, $recommended, $default, $sizes, $qualities, $rules, $verified, $source, $group = 'current', $aliases = array(), $lifecycle = array() ) {
			return array(
				'display_name' => $name, 'capabilities' => array( 'image' ), 'status' => $status,
				'recommended' => (bool) $recommended, 'default' => (bool) $default, 'group' => $group,
				'api_family' => 'image_generation', 'supports_reasoning' => false, 'reasoning_levels' => array(),
				'supports_temperature' => false, 'supports_verbosity' => false, 'supports_prompt_cache' => false,
				'supports_image_generation' => true, 'supported_sizes' => $sizes, 'supported_qualities' => $qualities,
				'pricing' => array(), 'image_price_rules' => $rules, 'verified_at' => $verified,
				'source_reference' => $source, 'legacy_aliases' => $aliases,
				'shutdown_date' => $lifecycle['shutdown_date'] ?? null, 'replacement' => (string) ( $lifecycle['replacement'] ?? '' ),
			);
		};
		$life = static function ( $shutdown_date, $replacement ) {
			return array( 'shutdown_date' => $shutdown_date, 'replacement' => $replacement );
		};
		$price = static function ( $in, $cached, $out, $from = null, $until = null, $cache_write = null, $cache_write_1h = null ) {
			return array( array(
				'effective_from' => $from, 'effective_until' => $until,
				'input_price_micro_usd_per_mtok' => (int) $in,
				'cached_input_price_micro_usd_per_mtok' => null === $cached ? null : (int) $cached,
				'cache_write_price_micro_usd_per_mtok' => null === $cache_write ? null : (int) $cache_write,
				'cache_write_1h_price_micro_usd_per_mtok' => null === $cache_write_1h ? null : (int) $cache_write_1h,
				'output_price_micro_usd_per_mtok' => (int) $out,
			) );
		};

		$verified = '2026-10-28';
		$openai_source = 'https://developers.openai.com/api/docs/pricing';
		$openai_deprecations = 'https://developers.openai.com/api/docs/deprecations';
		$google_source = 'https://ai.google.dev/gemini-api/docs/pricing';
		$google_deprecations = 'https://ai.google.dev/gemini-api/docs/deprecations';
		$deepseek_source = 'https://api-docs.deepseek.com/quick_start/pricing';
		$anthropic_source = 'https://platform.claude.com/docs/en/docs/about-claude/pricing';
		$openai_sizes = array( '1024x1024', '1024x1536', '1536x1024' );
		$openai_qualities = array( 'auto', 'low', 'medium', 'high' );
		$openai_levels_max = array( 'none', 'low', 'medium', 'high', 'xhigh', 'max' );
		$openai_levels_low_max = array( 'low', 'medium', 'high', 'xhigh', 'max' );
		// Gemini 3.6 Flash and 3.8 Flash share a time-limited price until 2026-12-31.
		$gemini_flash_prices = array_merge(
			$price( 750000, 75000, 3750000, null, '2026-12-31 23:59:59' ),
			$price( 1500000, 150000, 7500000, '2027-01-01', null )
		);
		// DeepSeek bills peak/off-peak since 2026-08-16; prices between 2026-08-16 and 2026-09-10 are not published as text.
		$deepseek_peak = array(
			'peak_weekdays_utc' => array( 1, 2, 3, 4, 5 ),
			'peak_hours_utc' => array( array( 1, 4 ), array( 6, 10 ) ),
		);

		$catalog = array(
			'openai' => array(
				'label' => 'OpenAI', 'capabilities' => array( 'text', 'image' ),
				'default_text_model' => 'gpt-5.6-luna', 'recommended_text_model' => 'gpt-5.6-luna',
				'default_image_model' => 'gpt-image-2', 'recommended_image_model' => 'gpt-image-2',
				'models' => array(
					'gpt-5.6-luna' => $text( 'GPT-5.6 Luna', 'stable', true, true, 'responses', true, $openai_levels_max, false, true, true, $price( 200000, 20000, 1200000, null, null, 250000 ), $verified, $openai_source, 'recommended' ),
					'gpt-6-luna' => $text( 'GPT-6 Luna', 'stable', false, false, 'responses', true, $openai_levels_max, false, true, true, $price( 100000, 10000, 500000 ), $verified, $openai_source, 'economic' ),
					'gpt-5.6-terra' => $text( 'GPT-5.6 Terra', 'stable', false, false, 'responses', true, $openai_levels_max, false, true, true, $price( 2000000, 200000, 12000000, null, null, 2500000 ), $verified, $openai_source, 'current' ),
					'gpt-6.1-terra' => $text( 'GPT-6.1 Terra', 'stable', false, false, 'responses', true, $openai_levels_max, false, true, true, $price( 1000000, 50000, 5000000 ), $verified, $openai_source, 'current' ),
					// Promotional price published "at least through 2026-11-21"; the later period keeps the last verified list price (2026-08-03).
					'gpt-5.6-sol' => $text( 'GPT-5.6 Sol', 'stable', false, false, 'responses', true, $openai_levels_max, false, true, true, array_merge(
						$price( 4000000, 400000, 20000000, null, '2026-11-21 23:59:59', 5000000 ),
						$price( 5000000, 500000, 30000000, '2026-11-22', null, 6250000 )
					), $verified, $openai_source, 'high_quality', array( 'gpt-5.6' ) ),
					'gpt-6.1-sol' => $text( 'GPT-6.1 Sol', 'stable', false, false, 'responses', true, $openai_levels_low_max, false, true, true, $price( 2000000, 100000, 10000000 ), $verified, $openai_source, 'high_quality' ),
					'gpt-6-astra' => $text( 'GPT-6 Astra', 'stable', false, false, 'responses', true, $openai_levels_low_max, false, true, true, $price( 10000000, 1000000, 50000000, null, null, 12500000 ), $verified, $openai_source, 'high_quality' ),
					'gpt-5.5' => $text( 'GPT-5.5', 'stable', false, false, 'responses', true, array( 'none', 'low', 'medium', 'high', 'xhigh' ), false, true, true, $price( 5000000, 500000, 30000000 ), $verified, $openai_source ),
					'gpt-5.4' => $text( 'GPT-5.4', 'stable', false, false, 'responses', true, array( 'none', 'low', 'medium', 'high', 'xhigh' ), false, true, true, $price( 2500000, 250000, 15000000 ), $verified, $openai_source ),
					'gpt-5.4-mini' => $text( 'GPT-5.4 Mini', 'stable', false, false, 'responses', true, array( 'none', 'low', 'medium', 'high', 'xhigh' ), false, true, true, $price( 750000, 75000, 4500000 ), $verified, $openai_source ),
					'gpt-5.2' => $text( 'GPT-5.2', 'stable', false, false, 'responses', true, array( 'none', 'low', 'medium', 'high', 'xhigh' ), false, true, true, $price( 1750000, 175000, 14000000 ), $verified, $openai_source, 'compatibility' ),
					'gpt-5.1' => $text( 'GPT-5.1', 'deprecated', false, false, 'responses', true, array( 'none', 'low', 'medium', 'high' ), false, true, true, $price( 1250000, 125000, 10000000 ), $verified, $openai_deprecations, 'compatibility', array(), $life( '2027-04-01', 'gpt-5.6-luna' ) ),
					'gpt-5' => $text( 'GPT-5', 'deprecated', false, false, 'responses', true, array( 'minimal', 'low', 'medium', 'high' ), false, true, true, $price( 1250000, 125000, 10000000 ), $verified, $openai_deprecations, 'compatibility', array(), $life( '2026-12-11', 'gpt-5.6-luna' ) ),
					'gpt-5-mini' => $text( 'GPT-5 Mini', 'deprecated', false, false, 'responses', true, array( 'minimal', 'low', 'medium', 'high' ), false, true, true, $price( 250000, 25000, 2000000 ), $verified, $openai_deprecations, 'compatibility', array(), $life( '2026-12-11', 'gpt-5.6-luna' ) ),
					'gpt-5-nano' => $text( 'GPT-5 Nano', 'deprecated', false, false, 'responses', true, array( 'minimal', 'low', 'medium', 'high' ), false, true, true, $price( 50000, 5000, 400000 ), $verified, $openai_deprecations, 'compatibility', array(), $life( '2026-12-11', 'gpt-5.6-luna' ) ),
					'gpt-5-chat-latest' => $text( 'GPT-5 Chat Latest', 'retired', false, false, 'responses', false, array(), false, false, true, $price( 1250000, 125000, 10000000 ), $verified, $openai_deprecations, 'compatibility', array(), $life( '2026-07-23', 'gpt-5.6-luna' ) ),
					'gpt-5-codex' => $text( 'GPT-5 Codex', 'retired', false, false, 'responses', false, array(), false, false, true, $price( 1250000, 125000, 10000000 ), $verified, $openai_deprecations, 'compatibility', array(), $life( '2026-07-23', 'gpt-5.6-luna' ) ),
					'gpt-4.1' => $text( 'GPT-4.1', 'deprecated', false, false, 'responses', false, array(), true, false, true, $price( 2000000, 500000, 8000000 ), $verified, $openai_deprecations, 'compatibility', array(), $life( '2027-01-14', 'gpt-5.6-luna' ) ),
					'gpt-4.1-mini' => $text( 'GPT-4.1 Mini', 'deprecated', false, false, 'responses', false, array(), true, false, true, $price( 400000, 100000, 1600000 ), $verified, $openai_deprecations, 'compatibility', array(), $life( '2027-01-14', 'gpt-5.6-luna' ) ),
					'gpt-4.1-nano' => $text( 'GPT-4.1 Nano', 'retired', false, false, 'responses', false, array(), true, false, true, $price( 100000, 25000, 400000 ), $verified, $openai_deprecations, 'compatibility', array(), $life( '2026-10-23', 'gpt-5.6-luna' ) ),
					'gpt-image-2' => $image( 'GPT Image 2', 'stable', true, true, $openai_sizes, $openai_qualities, array(
						'low' => array( '1024x1024' => 6000, '1024x1536' => 5000, '1536x1024' => 5000 ),
						'medium' => array( '1024x1024' => 53000, '1024x1536' => 41000, '1536x1024' => 41000 ),
						'high' => array( '1024x1024' => 211000, '1024x1536' => 165000, '1536x1024' => 165000 ),
					), '2026-07-10', $openai_source, 'recommended' ),
					'gpt-image-1' => $image( 'GPT Image 1', 'retired', false, false, $openai_sizes, $openai_qualities, array(
						'low' => array( '1024x1024' => 11000, '1024x1536' => 16000, '1536x1024' => 16000 ),
						'medium' => array( '1024x1024' => 42000, '1024x1536' => 63000, '1536x1024' => 63000 ),
						'high' => array( '1024x1024' => 167000, '1024x1536' => 250000, '1536x1024' => 250000 ),
					), $verified, $openai_deprecations, 'compatibility', array(), $life( '2026-10-23', 'gpt-image-2' ) ),
					'gpt-image-1-mini' => $image( 'GPT Image 1 Mini', 'deprecated', false, false, $openai_sizes, $openai_qualities, array(
						'low' => array( '1024x1024' => 5000, '1024x1536' => 6000, '1536x1024' => 6000 ),
						'medium' => array( '1024x1024' => 11000, '1024x1536' => 15000, '1536x1024' => 15000 ),
						'high' => array( '1024x1024' => 36000, '1024x1536' => 52000, '1536x1024' => 52000 ),
					), $verified, $openai_deprecations, 'compatibility', array(), $life( '2026-12-01', 'gpt-image-2' ) ),
				),
			),
			'google' => array(
				'label' => 'Google (Gemini)', 'capabilities' => array( 'text', 'image' ),
				'default_text_model' => 'gemini-3.5-flash-lite', 'recommended_text_model' => 'gemini-3.8-flash',
				'default_image_model' => 'gemini-3.1-flash-image', 'recommended_image_model' => 'gemini-3.1-flash-image',
				'models' => array(
					'gemini-3.8-flash' => $text( 'Gemini 3.8 Flash', 'stable', true, false, 'generate_content', true, array( 'low', 'medium', 'high' ), false, false, true, $gemini_flash_prices, $verified, $google_source, 'recommended' ),
					'gemini-3.6-flash' => $text( 'Gemini 3.6 Flash', 'stable', false, false, 'generate_content', true, array( 'minimal', 'low', 'medium', 'high' ), false, false, true, $gemini_flash_prices, $verified, $google_source, 'current' ),
					'gemini-4-argon' => $text( 'Gemini 4 Argon', 'stable', false, false, 'generate_content', true, array(), false, false, true, array_merge(
						$price( 2000000, 100000, 10000000, null, '2026-11-30 23:59:59' ),
						$price( 4000000, 200000, 20000000, '2026-12-01', null )
					), $verified, $google_source, 'high_quality' ),
					'gemini-3.5-flash-lite' => $text( 'Gemini 3.5 Flash-Lite', 'stable', false, true, 'generate_content', true, array( 'minimal', 'low', 'medium', 'high' ), false, false, true, $price( 300000, 30000, 2500000 ), $verified, $google_source, 'economic' ),
					// Not shut down: Google routes this endpoint to gemini-3.6-flash. Its own price is no longer published.
					'gemini-3.5-flash' => $text( 'Gemini 3.5 Flash', 'deprecated', false, false, 'generate_content', true, array( 'minimal', 'low', 'medium', 'high' ), false, false, true, $price( 1500000, 150000, 9000000 ), '2026-08-03', $google_deprecations, 'compatibility', array(), $life( null, 'gemini-3.6-flash' ) ),
					// Stable, but Google limits 2.5 access to projects that already used it.
					'gemini-2.5-pro' => $text( 'Gemini 2.5 Pro', 'compatibility', false, false, 'generate_content', true, array( 'low', 'medium', 'high' ), true, false, true, $price( 1250000, 125000, 10000000 ), $verified, $google_source, 'compatibility' ),
					'gemini-2.5-flash' => $text( 'Gemini 2.5 Flash', 'compatibility', false, false, 'generate_content', true, array( 'low', 'medium', 'high' ), true, false, true, $price( 300000, 30000, 2500000 ), $verified, $google_source, 'compatibility' ),
					'gemini-2.5-flash-lite' => $text( 'Gemini 2.5 Flash-Lite', 'compatibility', false, false, 'generate_content', true, array( 'low', 'medium', 'high' ), true, false, true, $price( 100000, 10000, 400000 ), $verified, $google_source, 'compatibility' ),
					'gemini-3.1-flash-image' => $image( 'Nano Banana 2', 'stable', true, true, array( '512x512', '1024x1024', '2048x2048', '4096x4096' ), array( 'standard' ), array( 'standard' => array( '512x512' => 45000, '1024x1024' => 67000, '2048x2048' => 101000, '4096x4096' => 151000 ) ), $verified, $google_source, 'recommended' ),
					'gemini-3.1-flash-lite-image' => $image( 'Nano Banana 2 Lite', 'stable', false, false, array( '1024x1024' ), array( 'standard' ), array( 'standard' => array( '1024x1024' => 33600 ) ), $verified, $google_source, 'economic' ),
					'gemini-3-pro-image' => $image( 'Nano Banana Pro', 'stable', false, false, array( '1024x1024', '2048x2048', '4096x4096' ), array( 'standard' ), array( 'standard' => array( '1024x1024' => 134000, '2048x2048' => 134000, '4096x4096' => 240000 ) ), $verified, $google_source, 'high_quality' ),
					'imagen-3.0-generate-002' => $image( 'Imagen 3', 'retired', false, false, array(), array(), array(), $verified, $google_deprecations, 'compatibility', array( 'imagen-2', 'imagen-3.0-generate-001' ), $life( '2025-11-10', 'gemini-3.1-flash-image' ) ),
					'imagen-4.0-generate-001' => $image( 'Imagen 4', 'retired', false, false, array(), array(), array(), $verified, $google_deprecations, 'compatibility', array(), $life( '2026-08-17', 'gemini-3.1-flash-image' ) ),
				),
			),
			'deepseek' => array(
				'label' => 'DeepSeek', 'capabilities' => array( 'text' ),
				'default_text_model' => 'deepseek-flash', 'recommended_text_model' => 'deepseek-flash',
				'default_image_model' => '', 'recommended_image_model' => '',
				'models' => array(
					// deepseek-v4-flash is still accepted by the API and routed to the current Flash model at the Flash price.
					'deepseek-flash' => $text( 'DeepSeek Flash', 'stable', true, true, 'openai_chat', true, array( 'disabled', 'low', 'medium', 'high' ), true, false, true, array(
						$price( 140000, 2800, 280000, null, '2026-08-16 15:59:59 UTC' )[0],
						array_merge( $price( 300000, 6000, 1200000, '2026-09-10 04:00:00 UTC', null )[0], $deepseek_peak, array(
							'offpeak_input_price_micro_usd_per_mtok' => 150000,
							'offpeak_cached_input_price_micro_usd_per_mtok' => 3000,
							'offpeak_output_price_micro_usd_per_mtok' => 600000,
						) ),
					), $verified, $deepseek_source, 'recommended', array( 'deepseek-v4-flash', 'deepseek-chat', 'deepseek-reasoner' ) ),
					'deepseek-v4-pro' => $text( 'DeepSeek V4 Pro', 'stable', false, false, 'openai_chat', true, array( 'disabled', 'low', 'medium', 'high' ), true, false, true, array(
						$price( 435000, 3625, 870000, null, '2026-08-16 15:59:59 UTC' )[0],
						array_merge( $price( 1320000, 44000, 3960000, '2026-09-10 04:00:00 UTC', null )[0], $deepseek_peak, array(
							'offpeak_input_price_micro_usd_per_mtok' => 660000,
							'offpeak_cached_input_price_micro_usd_per_mtok' => 22000,
							'offpeak_output_price_micro_usd_per_mtok' => 1980000,
						) ),
					), $verified, $deepseek_source, 'high_quality' ),
				),
			),
			'anthropic' => array(
				'label' => 'Anthropic', 'capabilities' => array( 'text' ),
				'default_text_model' => 'claude-sonnet-5-5', 'recommended_text_model' => 'claude-sonnet-5-5',
				'default_image_model' => '', 'recommended_image_model' => '',
				'models' => array(
					'claude-sonnet-5-5' => $text( 'Claude Sonnet 5.5', 'stable', true, true, 'messages', true, array( 'adaptive' ), false, false, true, $price( 2000000, 100000, 10000000, null, null, 2500000, 4000000 ), $verified, $anthropic_source, 'recommended' ),
					// Haiku 5.5 doubles its rates above 100k prompt tokens; only the lower tier is modeled.
					'claude-haiku-5-5' => $text( 'Claude Haiku 5.5', 'stable', false, false, 'messages', true, array( 'adaptive' ), false, false, true, array(
						array_merge( $price( 100000, 10000, 500000, null, null, 125000, 200000 )[0], array( 'max_prompt_tokens' => 100000 ) ),
					), $verified, $anthropic_source, 'economic' ),
					'claude-opus-5-5' => $text( 'Claude Opus 5.5', 'stable', false, false, 'messages', true, array( 'adaptive' ), false, false, true, $price( 4000000, 200000, 20000000, null, null, 5000000, 8000000 ), $verified, $anthropic_source, 'high_quality' ),
					'claude-fable-5-1' => $text( 'Claude Fable 5.1', 'stable', false, false, 'messages', true, array( 'adaptive' ), false, false, true, $price( 10000000, 250000, 50000000, null, null, 12500000, 20000000 ), $verified, $anthropic_source, 'high_quality' ),
					// The scheduled 2026-09-01 increase to $3/$15 was cancelled; $2/$10 is the standard price.
					'claude-sonnet-5' => $text( 'Claude Sonnet 5', 'compatibility', false, false, 'messages', true, array( 'adaptive' ), false, false, true, $price( 2000000, 200000, 10000000, null, null, 2500000, 4000000 ), $verified, $anthropic_source, 'compatibility' ),
					'claude-opus-5' => $text( 'Claude Opus 5', 'compatibility', false, false, 'messages', true, array( 'adaptive' ), false, false, true, $price( 5000000, 500000, 25000000, null, null, 6250000, 10000000 ), $verified, $anthropic_source, 'compatibility' ),
					'claude-fable-5' => $text( 'Claude Fable 5', 'compatibility', false, false, 'messages', true, array( 'adaptive' ), false, false, true, $price( 10000000, 1000000, 50000000, null, null, 12500000, 20000000 ), $verified, $anthropic_source, 'compatibility' ),
					'claude-haiku-4-5-20251001' => $text( 'Claude Haiku 4.5', 'compatibility', false, false, 'messages', true, array( 'extended' ), false, false, true, $price( 1000000, 100000, 5000000, null, null, 1250000, 2000000 ), $verified, $anthropic_source, 'compatibility', array( 'claude-haiku-4-5' ) ),
				),
			),
		);

		return (array) apply_filters( 'cbia_provider_model_catalog', $catalog );
	}
}

if ( ! function_exists( 'cbia_provider_catalog_get' ) ) {
	function cbia_provider_catalog_get( string $provider ): array {
		$catalog = cbia_provider_model_catalog();
		return isset( $catalog[ $provider ] ) && is_array( $catalog[ $provider ] ) ? $catalog[ $provider ] : array();
	}
}

if ( ! function_exists( 'cbia_provider_catalog_model' ) ) {
	function cbia_provider_catalog_model( string $provider, string $model ): array {
		$provider_data = cbia_provider_catalog_get( $provider );
		if ( isset( $provider_data['models'][ $model ] ) ) return $provider_data['models'][ $model ];
		foreach ( (array) ( $provider_data['models'] ?? array() ) as $definition ) {
			if ( in_array( $model, (array) ( $definition['legacy_aliases'] ?? array() ), true ) ) return $definition;
		}
		return array();
	}
}

if ( ! function_exists( 'cbia_provider_catalog_model_status' ) ) {
	/**
	 * Effective lifecycle status: a deprecated model is retired from its shutdown date (UTC) on.
	 * Models missing from the catalog are 'unknown', never 'retired'.
	 */
	function cbia_provider_catalog_model_status( string $provider, string $model, $timestamp = null ): string {
		$definition = cbia_provider_catalog_model( $provider, $model );
		if ( empty( $definition ) ) return 'unknown';
		$status = (string) ( $definition['status'] ?? '' );
		$shutdown = (string) ( $definition['shutdown_date'] ?? '' );
		if ( 'retired' !== $status && '' !== $shutdown ) {
			$shutdown_ts = strtotime( $shutdown . ' 00:00:00 UTC' );
			$when = null === $timestamp ? time() : ( is_numeric( $timestamp ) ? (int) $timestamp : strtotime( (string) $timestamp ) );
			if ( false !== $shutdown_ts && false !== $when && $when >= $shutdown_ts ) $status = 'retired';
		}
		return $status;
	}
}

if ( ! function_exists( 'cbia_provider_catalog_model_ids' ) ) {
	/**
	 * Selectable IDs by default. Pricing and history callers pass $include_retired = true.
	 */
	function cbia_provider_catalog_model_ids( string $provider, string $capability, bool $include_preview = false, bool $include_retired = false, $timestamp = null ): array {
		$provider_data = cbia_provider_catalog_get( $provider );
		$ids = array();
		foreach ( (array) ( $provider_data['models'] ?? array() ) as $id => $definition ) {
			if ( ! in_array( $capability, (array) ( $definition['capabilities'] ?? array() ), true ) ) continue;
			if ( ! $include_preview && 'preview' === ( $definition['status'] ?? '' ) ) continue;
			if ( ! $include_retired && 'retired' === cbia_provider_catalog_model_status( $provider, (string) $id, $timestamp ) ) continue;
			$ids[] = (string) $id;
		}
		return $ids;
	}
}

if ( ! function_exists( 'cbia_provider_catalog_runtime_model' ) ) {
	/**
	 * Model that may be sent to the provider API. A retired model is never sent: it resolves to its
	 * replacement, then to the provider default, always inside the same provider and capability.
	 * An unknown model is returned unchanged. 'model' is empty when no valid replacement exists.
	 */
	function cbia_provider_catalog_runtime_model( string $provider, string $capability, string $model, $timestamp = null ): array {
		$requested = trim( $model );
		$definition = '' === $requested ? array() : cbia_provider_catalog_model( $provider, $requested );
		$result = array(
			'model' => $requested,
			'requested' => $requested,
			'status' => '' === $requested ? 'unknown' : cbia_provider_catalog_model_status( $provider, $requested, $timestamp ),
			'shutdown_date' => (string) ( $definition['shutdown_date'] ?? '' ),
			'replaced' => false,
		);
		if ( 'retired' !== $result['status'] ) return $result;

		$provider_data = cbia_provider_catalog_get( $provider );
		$candidates = array(
			(string) ( $definition['replacement'] ?? '' ),
			(string) ( $provider_data[ 'image' === $capability ? 'default_image_model' : 'default_text_model' ] ?? '' ),
		);
		$seen = array( $requested => true );
		while ( $candidates ) {
			$candidate = array_shift( $candidates );
			if ( '' === $candidate || isset( $seen[ $candidate ] ) ) continue;
			$seen[ $candidate ] = true;
			$candidate_definition = cbia_provider_catalog_model( $provider, $candidate );
			if ( ! in_array( $capability, (array) ( $candidate_definition['capabilities'] ?? array() ), true ) ) continue;
			if ( 'retired' === cbia_provider_catalog_model_status( $provider, $candidate, $timestamp ) ) {
				array_unshift( $candidates, (string) ( $candidate_definition['replacement'] ?? '' ) );
				continue;
			}
			$result['model'] = $candidate;
			$result['replaced'] = true;
			return $result;
		}
		$result['model'] = '';
		return $result;
	}
}

if ( ! function_exists( 'cbia_provider_catalog_output_price' ) ) {
	function cbia_provider_catalog_output_price( string $provider, string $model, $timestamp = null ): ?int {
		$period = cbia_provider_catalog_price_period( $provider, $model, $timestamp );
		return isset( $period['output_price_micro_usd_per_mtok'] ) ? (int) $period['output_price_micro_usd_per_mtok'] : null;
	}
}

if ( ! function_exists( 'cbia_provider_catalog_recommended_model' ) ) {
	function cbia_provider_catalog_recommended_model( string $provider, string $capability ): string {
		$data = cbia_provider_catalog_get( $provider );
		$key = 'image' === $capability ? 'recommended_image_model' : 'recommended_text_model';
		return (string) ( $data[ $key ] ?? '' );
	}
}

if ( ! function_exists( 'cbia_provider_catalog_price_period' ) ) {
	function cbia_provider_catalog_price_period( string $provider, string $model, $timestamp = null ): array {
		$definition = cbia_provider_catalog_model( $provider, $model );
		$when = null === $timestamp ? time() : ( is_numeric( $timestamp ) ? (int) $timestamp : strtotime( (string) $timestamp ) );
		foreach ( (array) ( $definition['pricing'] ?? array() ) as $period ) {
			$from = empty( $period['effective_from'] ) ? null : strtotime( (string) $period['effective_from'] );
			$until = empty( $period['effective_until'] ) ? null : strtotime( (string) $period['effective_until'] );
			if ( ( null === $from || $when >= $from ) && ( null === $until || $when <= $until ) ) return $period;
		}
		return array();
	}
}

if ( ! function_exists( 'cbia_provider_catalog_text_price_table' ) ) {
	function cbia_provider_catalog_text_price_table( $timestamp = null ): array {
		$table = array();
		foreach ( cbia_provider_model_catalog() as $provider => $provider_data ) {
			foreach ( (array) ( $provider_data['models'] ?? array() ) as $id => $definition ) {
				if ( ! in_array( 'text', (array) ( $definition['capabilities'] ?? array() ), true ) ) continue;
				$period = cbia_provider_catalog_price_period( (string) $provider, (string) $id, $timestamp );
				if ( empty( $period ) ) continue;
				$row = array(
					'in' => (int) $period['input_price_micro_usd_per_mtok'] / 1000000,
					'cin' => null === $period['cached_input_price_micro_usd_per_mtok'] ? (int) $period['input_price_micro_usd_per_mtok'] / 1000000 : (int) $period['cached_input_price_micro_usd_per_mtok'] / 1000000,
					'out' => (int) $period['output_price_micro_usd_per_mtok'] / 1000000,
				);
				$table[ $id ] = $row;
				foreach ( (array) ( $definition['legacy_aliases'] ?? array() ) as $alias ) $table[ $alias ] = $row;
			}
		}
		return $table;
	}
}

if ( ! function_exists( 'cbia_provider_catalog_image_price_rules' ) ) {
	function cbia_provider_catalog_image_price_rules( string $provider, string $model ): array {
		$definition = cbia_provider_catalog_model( $provider, $model );
		return (array) ( $definition['image_price_rules'] ?? array() );
	}
}

if ( ! function_exists( 'cbia_provider_catalog_image_price_micro_usd' ) ) {
	function cbia_provider_catalog_image_price_micro_usd( string $provider, string $model, string $quality, string $size ): ?int {
		$rules = cbia_provider_catalog_image_price_rules( $provider, $model );
		if ( isset( $rules[ $quality ][ $size ] ) && is_numeric( $rules[ $quality ][ $size ] ) ) {
			return max( 0, (int) $rules[ $quality ][ $size ] );
		}
		return null;
	}
}
