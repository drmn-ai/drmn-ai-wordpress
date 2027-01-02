<?php
/**
 * Settings sanitization, and the tabbed form that posts every field together.
 *
 * Copyright (C) 2026 Arnaud Budkiewicz
 */

declare(strict_types=1);

namespace DoormanAi\Tests;

use DoormanAi\Core\ProviderCatalog;
use DoormanAi\WordPress\Admin;
use DoormanAi\WordPress\Plugin;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

final class AdminSettingsTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['doorman_test_options'] = array();
		$GLOBALS['doorman_test_deleted'] = array();
		$_POST                           = array();
		$_GET                            = array();
	}

	public function testMaskedAndEmptyKeysAreKeptUntilForgetIsChecked(): void {
		$this->save( array( 'api_key' => 'sk-live-1234', 'deepgram_api_key' => 'dg-live-9876' ) );
		$admin = $this->admin();

		$kept = $admin->sanitize( array( 'api_key' => str_repeat( '•', 12 ) . '1234', 'deepgram_api_key' => '' ) );
		$this->assertSame( 'sk-live-1234', $kept['api_key'] );
		$this->assertSame( 'dg-live-9876', $kept['deepgram_api_key'] );

		$replaced = $admin->sanitize( array( 'api_key' => ' sk-new ', 'deepgram_api_key' => 'dg-new' ) );
		$this->assertSame( 'sk-new', $replaced['api_key'] );
		$this->assertSame( 'dg-new', $replaced['deepgram_api_key'] );

		$forgotten = $admin->sanitize(
			array(
				'api_key'             => str_repeat( '•', 12 ) . '1234',
				'forget_key'          => '1',
				'deepgram_api_key'    => str_repeat( '•', 12 ) . '9876',
				'forget_deepgram_key' => '1',
			)
		);
		$this->assertSame( '', $forgotten['api_key'] );
		$this->assertSame( '', $forgotten['deepgram_api_key'] );
	}

	public function testProviderFieldsKeepCustomValuesAndExistingRules(): void {
		$this->save(
			array(
				'model'                  => 'grok-4.7',
				'voice_name'             => 'eve',
				'deepgram_listen_model'  => 'flux-general-en',
				'deepgram_think_model'   => 'gpt-4o-mini',
				'deepgram_speak_model'   => 'aura-2-thalia-en',
				'base_url'               => 'https://api.x.ai/v1',
				'voice_provider'         => 'xai',
			)
		);
		$out = $this->admin()->sanitize(
			array(
				'base_url'                       => 'https://api.openai.com/v1/',
				'model_choice'                   => ProviderCatalog::CUSTOM,
				'model_custom'                   => ' gpt-4.1 ',
				'voice_name_choice'              => 'ara',
				'voice_name_custom'              => 'not-used',
				'voice_model'                    => 'grok-voice-3.0',
				'voice_provider'                 => 'Deepgram',
				'deepgram_listen_model_choice'   => ProviderCatalog::CUSTOM,
				'deepgram_listen_model_custom'   => str_repeat( 'n', 121 ),
				'deepgram_think_provider'        => 'Anthropic',
				'deepgram_think_model_choice'    => 'claude-haiku-4-5',
				'deepgram_speak_model'           => 'flux-kit-en',
				'deepgram_region'                => 'EU',
				'deepgram_think_endpoint'        => 'http://llm.example/v1/chat/completions',
			)
		);

		$this->assertSame( 'https://api.openai.com/v1', $out['base_url'] );
		$this->assertSame( 'gpt-4.1', $out['model'] );
		$this->assertSame( 'ara', $out['voice_name'] );
		$this->assertSame( 'grok-voice-3.0', $out['voice_model'] );
		$this->assertSame( 'deepgram', $out['voice_provider'] );
		$this->assertSame( str_repeat( 'n', 120 ), $out['deepgram_listen_model'] );
		$this->assertSame( 'anthropic', $out['deepgram_think_provider'] );
		$this->assertSame( 'claude-haiku-4-5', $out['deepgram_think_model'] );
		$this->assertSame( 'flux-kit-en', $out['deepgram_speak_model'] );
		$this->assertSame( 'eu', $out['deepgram_region'] );
		$this->assertSame( '', $out['deepgram_think_endpoint'] );
		$this->assertArrayNotHasKey( 'model_choice', $out );
		$this->assertArrayNotHasKey( 'model_custom', $out );
	}

	public function testMissingDeepgramModelKeepsTheSavedValueAndEmptyCustomFallsBack(): void {
		$this->save(
			array(
				'deepgram_listen_model' => 'nova-2',
				'deepgram_think_model'  => 'custom-think',
				'deepgram_speak_model'  => 'aura-2-luna-en',
			)
		);
		$out = $this->admin()->sanitize(
			array(
				'model_choice'                    => ProviderCatalog::CUSTOM,
				'model_custom'                    => '',
				'deepgram_speak_model_choice'     => ProviderCatalog::CUSTOM,
				'deepgram_speak_model_custom'     => '  ',
			)
		);

		$this->assertSame( 'grok-4.7', $out['model'] );
		$this->assertSame( 'nova-2', $out['deepgram_listen_model'] );
		$this->assertSame( 'custom-think', $out['deepgram_think_model'] );
		$this->assertSame( 'aura-2-thalia-en', $out['deepgram_speak_model'] );
	}

	public function testChangedDoormanNameKeepsTheDraftLimitAndSavedNameStays(): void {
		$long = str_repeat( 'N', 101 );
		$this->save( array( 'assistant_name' => $long ) );
		$this->assertSame( $long, $this->admin()->sanitize( array( 'assistant_name' => $long ) )['assistant_name'] );
		$this->assertSame( str_repeat( 'M', 100 ), $this->admin()->sanitize( array( 'assistant_name' => str_repeat( 'M', 101 ) ) )['assistant_name'] );
	}

	public function testLegacyPlainFieldsAndCheckboxesStillSanitize(): void {
		$this->save( array( 'chat_enabled' => 1, 'assistant_name' => 'Ada', 'instructions' => 'Be brief.' ) );
		$out = $this->admin()->sanitize(
			array(
				'model'            => ' grok-legacy ',
				'assistant_name'   => '',
				'instructions'     => str_repeat( 'a', 4001 ),
				'greeting'         => "Hello\nthere",
				'base_url'         => 'http://insecure.example/v1',
				'widget_position'  => 'top-left',
				'color'            => 'blue',
				'daily_replies'    => '999999',
				'daily_voice'      => '-4',
				'voice_minutes'    => '0',
				'max_reply_tokens' => '20000',
				'alerts_email'     => 'not-an-email',
				'requests_email'   => 'owner@example.com',
				'chat_enabled'     => '1',
				'voice_enabled'    => '1',
			)
		);

		$this->assertSame( 'grok-legacy', $out['model'] );
		$this->assertSame( '', $out['assistant_name'] );
		$this->assertSame( 4000, strlen( $out['instructions'] ) );
		$this->assertSame( "Hello\nthere", $out['greeting'] );
		$this->assertSame( 'https://api.x.ai/v1', $out['base_url'] );
		$this->assertSame( 'bottom-right', $out['widget_position'] );
		$this->assertSame( '#1f2937', $out['color'] );
		$this->assertSame( 100000, $out['daily_replies'] );
		$this->assertSame( 0, $out['daily_voice'] );
		$this->assertSame( 1, $out['voice_minutes'] );
		$this->assertSame( 16000, $out['max_reply_tokens'] );
		$this->assertSame( '', $out['alerts_email'] );
		$this->assertSame( 'owner@example.com', $out['requests_email'] );
		$this->assertSame( 1, $out['chat_enabled'] );
		$this->assertSame( 1, $out['voice_enabled'] );
		$this->assertSame( 0, $out['agents_enabled'] );
		$this->assertSame( 0, $out['alerts_enabled'] );
		$this->assertSame(
			array( 'dai_overview', 'doorman_ai_provider_check', 'doorman_ai_voice_check' ),
			$GLOBALS['doorman_test_deleted']
		);
	}

	public function testCapabilityRowsKeepAnUnknownAddOn(): void {
		$this->save(
			array(
				'capabilities' => array(
					'legacy-addon' => array( 'enabled' => 1, 'note' => 'keep' ),
				),
			)
		);
		$out = $this->admin()->sanitize(
			array(
				'capabilities' => array(
					'lead-capture' => array(
						'enabled'   => '1',
						'recipient' => 'owner@example.com',
						'webhook'   => 'http://hooks.example/lead',
					),
				),
			)
		);

		$this->assertSame( array( 'enabled' => 1, 'note' => 'keep' ), $out['capabilities']['legacy-addon'] );
		$this->assertSame( 1, $out['capabilities']['lead-capture']['enabled'] );
		$this->assertSame( 'owner@example.com', $out['capabilities']['lead-capture']['recipient'] );
		$this->assertSame( '', $out['capabilities']['lead-capture']['webhook'] );
		$this->assertSame( 0, $out['capabilities']['woocommerce']['enabled'] );
	}

	public function testCalendarBookingKeepsTheMaskedSecretAndClampsNumbers(): void {
		$this->save(
			array(
				'capabilities' => array(
					'calendar-booking' => array( 'enabled' => 1, 'client_id' => 'id.apps', 'client_secret' => 'GOCSPX-secret-abcd' ),
				),
			)
		);
		$out = $this->admin()->sanitize(
			array(
				'capabilities' => array(
					'calendar-booking' => array(
						'enabled'       => '1',
						'client_id'     => ' id.apps ',
						'client_secret' => str_repeat( '•', 12 ) . 'abcd',
						'calendar'      => 'primary',
						'notice'        => '',
						'days'          => '400',
						'length'        => '-5',
					),
				),
			)
		);
		$row = $out['capabilities']['calendar-booking'];
		$this->assertSame( 1, $row['enabled'] );
		$this->assertSame( 'id.apps', $row['client_id'] );
		$this->assertSame( 'GOCSPX-secret-abcd', $row['client_secret'] );
		$this->assertSame( '', $row['calendar'] );
		$this->assertSame( '', $row['notice'] );
		$this->assertSame( 60, $row['days'] );
		$this->assertSame( 0, $row['length'] );

		$html = $this->formHtml( array( 'capabilities' => array( 'calendar-booking' => array( 'client_secret' => 'GOCSPX-secret-abcd' ) ) ) );
		$this->assertStringNotContainsString( 'GOCSPX-secret-abcd', $html );
		$this->assertStringContainsString( 'abcd', $html );
	}

	public function testMissingCapabilityPostKeepsTheSavedRows(): void {
		$saved = array( 'lead-capture' => array( 'enabled' => 1, 'recipient' => 'owner@example.com' ) );
		$this->save( array( 'capabilities' => $saved ) );
		$out = $this->admin()->sanitize( array() );
		$this->assertSame( $saved, $out['capabilities'] );
	}

	public function testMuseRequiresItsOwnKeyOnSwitch(): void {
		$this->save( array( 'api_key' => 'old-key', 'base_url' => 'https://api.x.ai/v1' ) );
		$input = array( 'chat_provider' => 'meta', 'api_key' => '••••-key' );
		$this->assertSame( 'https://api.x.ai/v1', $this->admin()->sanitize( $input )['base_url'] );
		$input['api_key'] = 'new-key';
		$out = $this->admin()->sanitize( $input );
		$this->assertSame( 'https://api.meta.ai/v1', $out['base_url'] );
		$this->assertSame( 'muse-spark-1.3', $out['model'] );
		$this->assertSame( 'new-key', $out['api_key'] );
	}

	public function testChatProviderChoiceAppliesWithoutJavaScript(): void {
		$this->save( array( 'base_url' => 'https://api.x.ai/v1', 'model' => 'grok-4.7' ) );
		$openai = $this->admin()->sanitize(
			array(
				'chat_provider' => 'openai',
				'base_url'      => 'https://api.x.ai/v1',
				'model_choice'  => 'grok-4.7',
				'model'         => 'grok-4.7',
			)
		);
		$this->assertSame( 'https://api.openai.com/v1', $openai['base_url'] );
		$this->assertSame( 'gpt-6.2-sol', $openai['model'] );
		$this->assertArrayNotHasKey( 'chat_provider', $openai );

		$this->save( array( 'base_url' => 'https://llm.example/v1', 'model' => 'site-model' ) );
		$kept = $this->admin()->sanitize(
			array(
				'chat_provider' => 'custom',
				'base_url'      => 'https://llm.example/v1',
				'model_choice'  => ProviderCatalog::CUSTOM,
				'model_custom'  => 'site-model',
				'model'         => 'site-model',
			)
		);
		$this->assertSame( 'https://llm.example/v1', $kept['base_url'] );
		$this->assertSame( 'site-model', $kept['model'] );

		$typed = $this->admin()->sanitize(
			array(
				'chat_provider' => 'openai',
				'base_url'      => 'https://other.example/v1',
				'model_choice'  => ProviderCatalog::CUSTOM,
				'model_custom'  => 'site-model',
			)
		);
		$this->assertSame( 'https://other.example/v1', $typed['base_url'] );
		$this->assertSame( 'site-model', $typed['model'] );
	}

	public function testAModelThatLeftTheListIsKeptOnTheSameProvider(): void {
		// A refresh while the form was open dropped gpt-6.9-nova from the list; the form still posts it.
		$this->save( array( 'base_url' => 'https://api.openai.com/v1', 'model' => 'gpt-6.9-nova' ) );
		$same = $this->admin()->sanitize(
			array(
				'chat_provider' => 'openai',
				'base_url'      => 'https://api.openai.com/v1',
				'model_choice'  => 'gpt-6.9-nova',
				'model'         => 'gpt-6.9-nova',
			)
		);
		$this->assertSame( 'gpt-6.9-nova', $same['model'] );

		$this->save( array( 'base_url' => 'https://api.x.ai/v1', 'model' => 'gpt-6.9-nova' ) );
		$switched = $this->admin()->sanitize(
			array(
				'chat_provider' => 'openai',
				'base_url'      => 'https://api.x.ai/v1',
				'model_choice'  => 'grok-5',
				'model'         => 'grok-5',
			)
		);
		$this->assertSame( 'gpt-6.2-sol', $switched['model'], 'switching provider still picks its default' );
	}

	public function testSaveRedirectKeepsTheOpenTab(): void {
		$admin    = $this->admin();
		$settings = 'https://example.com/wp-admin/options-general.php?page=doorman-ai&settings-updated=1';

		$_POST['doorman_ai_tab'] = 'chat';
		$this->assertSame( $settings . '&tab=chat', $admin->preserveTab( $settings ) );

		$_POST['doorman_ai_tab'] = '../evil';
		$this->assertSame( $settings, $admin->preserveTab( $settings ) );

		$_POST['doorman_ai_tab'] = 'alerts';
		$this->assertSame( 'https://example.com/other', $admin->preserveTab( 'https://example.com/other' ) );
	}

	public function testKnowledgeFieldsSaveAndKeepTheirValues(): void {
		$this->save( array( 'business' => 'Old facts', 'pages_scope' => 'menus', 'skip_pages' => '12' ) );
		$out = $this->admin()->sanitize(
			array(
				'business'    => "Consultation: \$150.\nOnline or in person. <script>x</script>",
				'pages_scope' => 'everything',
				'skip_pages'  => "1479\n/home-classic/",
			)
		);
		$this->assertStringContainsString( "Consultation: \$150.\nOnline or in person.", $out['business'] );
		$this->assertStringNotContainsString( '<script>', $out['business'] );
		$this->assertSame( 'all', $out['pages_scope'] );
		$this->assertSame( "1479\n/home-classic/", $out['skip_pages'] );

		$kept = $this->admin()->sanitize( array() );
		$this->assertSame( 'menus', $kept['pages_scope'] );

		$html = $this->formHtml( array() );
		foreach ( array( 'business', 'pages_scope', 'skip_pages' ) as $field ) {
			$this->assertStringContainsString( 'name="doorman_ai_settings[' . $field . ']"', $html );
		}
	}

	public function testBookingCalendarKeepsOnlyHttpsAddresses(): void {
		$out = $this->admin()->sanitize( array( 'booking_url' => ' https://calendar.app.google/abc123 ', 'booking_label' => 'Book a consultation' ) );
		$this->assertSame( 'https://calendar.app.google/abc123', $out['booking_url'] );
		$this->assertSame( 'Book a consultation', $out['booking_label'] );
		foreach ( array( 'http://calendar.app.google/abc123', 'javascript:alert(1)', 'calendar.app.google/abc123' ) as $bad ) {
			$this->assertSame( '', $this->admin()->sanitize( array( 'booking_url' => $bad ) )['booking_url'], $bad );
		}
		$html = $this->formHtml( array() );
		$this->assertStringContainsString( 'name="doorman_ai_settings[booking_url]"', $html );
		$this->assertStringContainsString( 'name="doorman_ai_settings[booking_label]"', $html );
	}

	public function testEachVoiceListHasAPlayButtonAndTheRefreshLine(): void {
		$GLOBALS['doorman_test_options']['doorman_ai_provider_lists'] = array(
			'updated'   => time() - 7200,
			'keys'      => '',
			'providers' => array(
				'deepgram' => array(
					'at'    => time() - 7200,
					'ok'    => true,
					'error' => '',
					'lists' => array( 'deepgram_speak' => array( 'flux-brandnew-en' => 'flux-brandnew-en — new (Flux v2)' ) ),
				),
			),
		);
		\DoormanAi\WordPress\ProviderLists::apply();
		$html = $this->formHtml( array( 'api_key' => 'sk-live-1234', 'deepgram_api_key' => 'dg-1234' ) );
		\DoormanAi\Core\ProviderCatalog::useFetched( array() );
		unset( $GLOBALS['doorman_test_options']['doorman_ai_provider_lists'] );

		foreach ( array( 'xai', 'openai', 'gemini', 'deepgram' ) as $provider ) {
			$this->assertStringContainsString( 'class="button doorman-play" data-provider="' . $provider . '"', $html );
		}
		$this->assertSame( 4, substr_count( $html, 'class="button doorman-play"' ) );
		$this->assertStringContainsString( '<option value="flux-brandnew-en">flux-brandnew-en — new (Flux v2)</option>', $html );
		$this->assertStringContainsString( '<option value="flux-jordan-en">flux-jordan-en — male, American, featured (Flux v2)</option>', $html );
		$this->assertStringContainsString( 'Model and voice lists were refreshed from the providers 2 hours ago.', $html );
		$this->assertStringContainsString( 'action=doorman_ai_refresh_lists&_wpnonce=test-nonce', $html );
		$this->assertStringContainsString( '"action":"doorman_ai_voice_preview"', $html );
		$this->assertStringNotContainsString( 'dg-1234', $html );
	}

	public function testDefaultFormRendersEveryTabInsideOneForm(): void {
		$html = $this->formHtml( array( 'api_key' => 'sk-live-1234' ) );

		$this->assertSame( 1, substr_count( $html, '<form' ) );
		$this->assertStringContainsString( 'nav-tab-wrapper', $html );
		$nav = explode( '</nav>', $html )[0];
		$this->assertStringContainsString( 'view=inbox', $nav );
		$this->assertStringContainsString( '2 open requests', $nav );
		$this->assertStringContainsString( 'view=privacy', $nav );
		foreach ( array( 'Chat widget', 'Voice', 'House rules', 'Knowledge', 'Personal agents', 'Models', 'Usage &amp; limits' ) as $label ) {
			$this->assertStringContainsString( $label, $html );
		}
		foreach ( array( 'assistant', 'voice', 'requests', 'rules', 'integrations', 'knowledge', 'chat', 'alerts' ) as $id ) {
			$this->assertStringContainsString( 'id="doorman-panel-' . $id . '"', $html );
			$this->assertStringContainsString( 'data-tab="' . $id . '"', $html );
		}
		$this->assertStringContainsString( 'name="doorman_ai_tab"', $html );
		$this->assertStringContainsString( 'name="doorman_ai_settings[chat_provider]"', $html );
		$this->assertStringContainsString( 'name="doorman_ai_settings[model]"', $html );
		$this->assertStringContainsString( 'id="fd-chat_enabled"', $html );
		$this->assertStringContainsString( 'id="fd-voice_enabled"', $html );
		$this->assertMatchesRegularExpression( '/<option value="xai" selected="selected">xAI \(Grok\)/', $html );
		$this->assertMatchesRegularExpression( '/<option value="grok-4\.7" selected="selected">/', $html );
		$this->assertMatchesRegularExpression( '/<option value="eve" selected="selected">/', $html );
		$this->assertMatchesRegularExpression( '/<option value="grok-voice-latest" selected="selected">/', $html );
		$this->assertStringContainsString( 'value="__custom__"', $html );
		$this->assertDoesNotMatchRegularExpression( '/id="fd-chat-advanced"[^>]*\sopen/', $html );
		$this->assertMatchesRegularExpression( '/id="fd-xai-base-warning"[^>]*hidden/', $html );
		$this->assertStringContainsString( 'https://console.x.ai/', $html );
		$this->assertStringContainsString( 'name="doorman_ai_settings[forget_key]"', $html );
		$this->assertDoesNotMatchRegularExpression( '/style="display:\s*none"/', $html );
		foreach ( array( 'chat_enabled', 'voice_enabled', 'ask_link_text', 'agents_enabled', 'signin_enabled', 'requests_enabled', 'alerts_enabled', 'alerts_all_admins' ) as $field ) {
			$this->assertStringContainsString( 'name="doorman_ai_settings[' . $field . ']"', $html );
		}
		$this->assertStringContainsString( '"defaultModel":"grok-4.7"', $html );
		$this->assertStringContainsString( '"defaultModel":"gpt-6.2-sol"', $html );
		$this->assertStringContainsString( 'gpt-4o-mini', $html );
		$this->assertStringContainsString( 'flux-kit-en', $html );
		$this->assertStringContainsString( 'name="doorman_ai_settings[capabilities][lead-capture][enabled]"', $html );
	}

	public function testCustomSavedValuesRenderAsCustomAndOpenAdvanced(): void {
		$html = $this->formHtml(
			array(
				'base_url'              => 'https://llm.example/v1',
				'model'                 => 'site-model',
				'voice_name'            => 'studio',
				'voice_provider'        => 'deepgram',
				'deepgram_think_provider' => 'anthropic',
				'deepgram_think_model'  => 'claude-custom',
				'deepgram_speak_model'  => 'aura-2-asteria-en',
				'deepgram_think_endpoint' => 'https://llm.example/v1/chat/completions',
				'chat_enabled'          => 0,
			)
		);

		$this->assertMatchesRegularExpression( '/<option value="custom" selected="selected">Custom OpenAI-compatible/', $html );
		$this->assertMatchesRegularExpression( '/id="fd-model-choice"[^>]*>.*<option value="__custom__" selected="selected">/s', $html );
		$this->assertStringContainsString( 'name="doorman_ai_settings[model_custom]" value="site-model"', $html );
		$this->assertStringContainsString( 'name="doorman_ai_settings[voice_name_custom]" value="studio"', $html );
		$this->assertMatchesRegularExpression( '/id="fd-chat-advanced"[^>]*open/', $html );
		$this->assertMatchesRegularExpression( '/id="fd-deepgram-advanced"[^>]*open/', $html );
		$this->assertStringContainsString( 'doorman-chat is-off', $html );
		$this->assertStringContainsString( 'is-deepgram', $html );
		$this->assertMatchesRegularExpression( '/<option value="claude-haiku-4-5">/', $html );
		$this->assertStringContainsString( 'name="doorman_ai_settings[deepgram_think_model_custom]" value="claude-custom"', $html );
		$this->assertMatchesRegularExpression( '/<option value="aura-2-asteria-en" selected="selected">/', $html );
		$this->assertDoesNotMatchRegularExpression( '/id="fd-xai-base-warning"[^>]*hidden/', $html );
		$this->assertStringContainsString( 'https://api.x.ai/v1', $html );
	}

	private function admin(): Admin {
		return new Admin( new Plugin() );
	}

	/** @param array<string,mixed> $settings */
	private function save( array $settings ): void {
		$GLOBALS['doorman_test_options'][ Plugin::OPTION ] = $settings;
	}

	/** @param array<string,mixed> $settings */
	private function formHtml( array $settings ): string {
		$this->save( $settings );
		$admin  = $this->admin();
		$form   = new ReflectionMethod( Admin::class, 'settingsForm' );
		$catalog = new ReflectionMethod( Admin::class, 'scriptCatalog' );
		ob_start();
		try {
			// The shared navigation now precedes the settings form on every view.
			( new ReflectionMethod( Admin::class, 'settingsNav' ) )->invoke( $admin );
			$form->invoke( $admin );
			// The settings script gets this catalog through wp_add_inline_script(); see Admin::enqueue().
			echo wp_json_encode( $catalog->invoke( $admin ) );
			return (string) ob_get_clean();
		} catch ( \Throwable $error ) {
			ob_end_clean();
			throw $error;
		}
	}
}
