<?php
/** Fixtures for evidence-based model warnings. */
declare(strict_types=1);

use DoormanAi\Core\CatalogModelHealth;
use DoormanAi\Core\ProviderCatalog;

$complete = array( 'data' => array( array( 'id' => 'gpt-4.1-mini' ), array( 'id' => 'gpt-5.4-mini' ) ) );
$new      = array( 'data' => array( array( 'id' => 'gpt-5.4-mini' ) ) );
check( 'openai' === CatalogModelHealth::provider( ProviderCatalog::OPENAI_BASE . '/' ), 'official OpenAI endpoint matches' );
check( '' === CatalogModelHealth::provider( 'https://custom.example/v1' ), 'custom endpoint does not use vendor catalog' );
check( '' === CatalogModelHealth::provider( ProviderCatalog::OPENAI_BASE . '/proxy' ), 'nonstandard vendor URL is not a canonical chat endpoint' );
check( true === CatalogModelHealth::sees( 'openai', 'gpt-4.1-mini', $complete ), 'find exact model in raw unfiltered catalog' );
check( false === CatalogModelHealth::sees( 'openai', 'gpt-4.1-mini', $new ), 'model absent from second complete catalog' );
check( null === CatalogModelHealth::sees( 'openai', 'gpt-4.1-mini', $new + array( 'has_more' => true ) ), 'truncated page is inconclusive' );
check( null === CatalogModelHealth::sees( 'openai', 'gpt-4.1-mini', array( 'data' => array( array( 'id' => 'other' ), 'broken' ) ) ), 'malformed response is inconclusive' );
check( null === CatalogModelHealth::sees( 'openai', 'gpt-4.1-mini', array() ), 'failed refresh is inconclusive' );
check( null === CatalogModelHealth::sees( 'openai', 'gpt-4.1-mini', array( 'data' => array() ) ), 'empty list is inconclusive' );
check( true === CatalogModelHealth::sees( 'gemini', 'gemini-flash', array( 'models' => array( array( 'name' => 'models/gemini-flash' ) ) ) ), 'Gemini resource prefix is normalized' );
check( null === CatalogModelHealth::sees( 'gemini', 'gemini-flash', array( 'nextPageToken' => 'opaque', 'models' => array( array( 'name' => 'models/other' ) ) ) ), 'Gemini next page prevents an absence signal' );
check( 'unseen' === CatalogModelHealth::next( 'unseen', false ), 'never-advertised aliases do not trigger warnings' );
check( 'present' === CatalogModelHealth::next( 'unseen', true ), 'the first successful sighting establishes evidence' );
check( 'missing' === CatalogModelHealth::next( 'present', false ), 'confirmed absence from a list after prior presence flags a warning' );
check( 'present' === CatalogModelHealth::next( 'present', null ), 'outage cannot introduce a warning' );
check( 'missing' === CatalogModelHealth::next( 'missing', null ), 'outage does not undo the last confirmed observation' );
check( 'present' === CatalogModelHealth::next( 'missing', true ), 'a returned model clears the warning' );
check( true === CatalogModelHealth::sees( 'xai', 'grok-4.3', array( 'data' => array( array( 'id' => 'grok-4.3-1225', 'aliases' => array( 'grok-4.3' ) ) ) ) ), 'a saved alias listed beside a versioned id counts as advertised' );
check( false === CatalogModelHealth::sees( 'xai', 'grok-4.3', array( 'data' => array( array( 'id' => 'grok-4.3-1225', 'aliases' => 'grok-4.3' ) ) ) ), 'aliases must be a list' );
