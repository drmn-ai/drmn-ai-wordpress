<?php
/**
 * Provider outage isolation, with no WordPress.
 *
 * Copyright (C) 2026 Arnaud Budkiewicz
 *
 * @package DoormanAi
 */

declare(strict_types=1);

use DoormanAi\Core\Voice;
use DoormanAi\WordPress\ProviderHealth;

$isolates = new ReflectionMethod( ProviderHealth::class, 'isolatesProvider' );
$isolates->setAccessible( true );

$blocked = static function ( string $provider, string $cap, string $host, array $caps ) use ( $isolates ): bool {
	return (bool) $isolates->invoke( null, $provider, $cap, $host, $caps );
};

check( $blocked( Voice::PROVIDER_DEEPGRAM, 'text', 'api.deepgram.com', array( 'voice' ) ), 'a chat reply leaves an active Deepgram voice outage alone' );
check( ! $blocked( Voice::PROVIDER_DEEPGRAM, 'text', 'api.deepgram.com', array() ), 'a chat reply can recover after voice was turned off' );
check( ! $blocked( Voice::PROVIDER_DEEPGRAM, 'text', 'api.deepgram.com', array( 'text', 'voice' ) ), 'a chat reply can clear chat when both capabilities are down' );
check( $blocked( Voice::PROVIDER_DEEPGRAM, 'voice', 'api.x.ai', array( 'text' ) ), 'a Deepgram grant does not clear a chat outage on another host' );
check( ! $blocked( Voice::PROVIDER_XAI, 'text', 'api.deepgram.com', array( 'voice' ) ), 'xAI still shares one key, so chat and voice recover together' );
check( $blocked( Voice::PROVIDER_OPENAI, 'text', 'api.openai.com', array( 'voice' ) ), 'a chat reply leaves an OpenAI voice outage on its own key alone' );
check( $blocked( Voice::PROVIDER_GEMINI, 'text', 'generativelanguage.googleapis.com', array( 'voice' ) ), 'a chat reply leaves a Gemini voice outage on its own key alone' );

$own = new ReflectionMethod( ProviderHealth::class, 'ownVoiceKey' );
$own->setAccessible( true );
check( (bool) $own->invoke( null, Voice::PROVIDER_OPENAI, 'voice-key', 'chat-key' ), 'OpenAI voice with its own key fails on its own' );
check( (bool) $own->invoke( null, Voice::PROVIDER_GEMINI, 'voice-key', '' ), 'Gemini voice with no chat key fails on its own' );
check( ! (bool) $own->invoke( null, Voice::PROVIDER_OPENAI, 'chat-key', 'chat-key' ), 'OpenAI voice on the chat key shares chat\'s outages' );
check( ! (bool) $own->invoke( null, Voice::PROVIDER_XAI, 'voice-key', 'chat-key' ), 'xAI voice always shares chat\'s outages' );
check( ! (bool) $own->invoke( null, Voice::PROVIDER_DEEPGRAM, 'voice-key', 'chat-key' ), 'Deepgram is scoped by its host instead' );

$only = new ReflectionMethod( ProviderHealth::class, 'voiceOnlyFor' );
$only->setAccessible( true );
check( (bool) $only->invoke( null, Voice::PROVIDER_DEEPGRAM, '', true ), 'Check again asks Deepgram voice when chat has no key' );
check( (bool) $only->invoke( null, Voice::PROVIDER_OPENAI, '', true ), 'Check again and the hourly check ask OpenAI voice when chat has no key' );
check( (bool) $only->invoke( null, Voice::PROVIDER_GEMINI, '', true ), 'Check again and the hourly check ask Gemini voice when chat has no key' );
check( ! (bool) $only->invoke( null, Voice::PROVIDER_XAI, '', true ), 'xAI voice needs the chat key' );
check( ! (bool) $only->invoke( null, Voice::PROVIDER_OPENAI, 'chat-key', true ), 'with a chat key, the usual check runs' );
check( ! (bool) $only->invoke( null, Voice::PROVIDER_GEMINI, '', false ), 'voice that can\'t take calls isn\'t checked' );

$mark = new ReflectionMethod( ProviderHealth::class, 'openaiMark' );
$mark->setAccessible( true );
check( $mark->invoke( null, 'gpt-realtime-2.1', 'marin' ) !== $mark->invoke( null, 'gpt-realtime-bad', 'marin' ), 'an OpenAI secret result is tied to its model' );
check( $mark->invoke( null, 'gpt-realtime-2.1', 'marin' ) !== $mark->invoke( null, 'gpt-realtime-2.1', 'cedar' ), 'an OpenAI secret result is tied to its voice' );
check( $mark->invoke( null, '', '' ) === $mark->invoke( null, Voice::DEFAULT_OPENAI_MODEL, Voice::DEFAULT_OPENAI_VOICE ), 'an empty model or voice means the default one' );
check( $mark->invoke( null, 'gpt-realtime-2.1', 'marin' ) !== $mark->invoke( null, 'GPT-Realtime-2.1', 'Marin' ), 'a change of case is a different model and voice, as sent' );

$retires = new ReflectionMethod( ProviderHealth::class, 'voiceOutageRetiresWithoutChat' );
$retires->setAccessible( true );
$retired = static function ( bool $ready, string $key, bool $broken, array $caps ) use ( $retires ): bool {
	return (bool) $retires->invoke( null, $ready, $key, $broken, $caps );
};

check( $retired( false, '', true, array( 'voice' ) ), 'turning Deepgram voice off closes a voice-only outage when chat has no key' );
check( ! $retired( true, '', true, array( 'voice' ) ), 'voice that is still offered keeps its outage' );
check( ! $retired( false, 'chat-key', true, array( 'voice' ) ), 'a chat key is left for the chat check to recover' );
check( ! $retired( false, '', true, array( 'text', 'voice' ) ), 'a chat outage stays when voice is only part of it' );
check( ! $retired( false, '', false, array( 'voice' ) ), 'a healthy assistant has nothing to retire' );

$deepgram = ProviderHealth::voiceIdentity( Voice::PROVIDER_DEEPGRAM, true, 'dg-key' );
check( $deepgram === ProviderHealth::voiceIdentity( 'deepgram', true, 'dg-key', 'api.x.ai' ), 'a Deepgram identity ignores the chat host' );
check( $deepgram !== ProviderHealth::voiceIdentity( Voice::PROVIDER_DEEPGRAM, true, 'other-key' ), 'a different Deepgram key is a different voice configuration' );
check( $deepgram !== ProviderHealth::voiceIdentity( Voice::PROVIDER_DEEPGRAM, false, 'dg-key' ), 'turning voice off changes the voice configuration' );
$xai = ProviderHealth::voiceIdentity( Voice::PROVIDER_XAI, true, 'chat-key', 'api.x.ai' );
check( $xai !== $deepgram, 'switching voice provider changes the configuration a token result belongs to' );
check( $xai !== ProviderHealth::voiceIdentity( Voice::PROVIDER_XAI, true, 'chat-key', 'example.com' ), 'an xAI voice result is tied to the API host' );
check( ! str_contains( $deepgram, 'dg-key' ) && ! str_contains( $xai, 'chat-key' ), 'a voice identity does not contain the key' );

$applies = new ReflectionMethod( ProviderHealth::class, 'voiceResultApplies' );
$applies->setAccessible( true );
check( (bool) $applies->invoke( null, $deepgram, $deepgram ), 'a token result still applies to the configuration that requested it' );
check( ! (bool) $applies->invoke( null, $deepgram, $xai ), 'a token result does not apply after the voice provider changes' );
