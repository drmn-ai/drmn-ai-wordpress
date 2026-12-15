<?php
declare(strict_types=1);

use DoormanAi\Core\KnowledgeRules;

check( KnowledgeRules::placeholder( 'Lorem ipsum dolor sit amet, consectetur' ), 'lorem ipsum is placeholder text' );
check( KnowledgeRules::placeholder( "Some intro.\nDolor  sit amet here" ), 'dolor sit amet alone is placeholder text' );
check( ! KnowledgeRules::placeholder( 'Elena offers style consultations in San Diego.' ), 'real copy is not placeholder text' );
check( ! KnowledgeRules::placeholder( 'Ipsum lorem' ), 'reversed words are not placeholder text' );
$real = str_repeat( 'Elena helps you find a style that fits your life and your budget. ', 4 );
check( ! KnowledgeRules::placeholder( $real . "\nLorem ipsum dolor sit amet." ), 'a real page with one demo section is not a placeholder page' );
check( trim( $real ) === KnowledgeRules::withoutPlaceholder( $real . "\nLorem ipsum dolor sit amet." ), 'placeholder sentences are taken out' );
check( ! str_contains( KnowledgeRules::withoutPlaceholder( "Book a session. Lorem ipsum dolor. Call us!" ), 'ipsum' ) && str_contains( KnowledgeRules::withoutPlaceholder( "Book a session. Lorem ipsum dolor. Call us!" ), 'Call us!' ), 'the real sentences around placeholder ones stay' );

check( '/about/' === KnowledgeRules::path( 'about' ), 'a bare slug becomes a path' );
check( '/about/' === KnowledgeRules::path( '/About/' ), 'paths compare in lower case' );
check( '/about/' === KnowledgeRules::path( 'https://www.example.org/about?x=1#top' ), 'an address loses its host, query and fragment' );
check( '/lena-русский/' === KnowledgeRules::path( 'https://example.org/lena-%D1%80%D1%83%D1%81%D1%81%D0%BA%D0%B8%D0%B9/' ), 'an encoded path is decoded' );
check( '' === KnowledgeRules::path( 'https://example.org/' ) && '' === KnowledgeRules::path( '/' ), 'the home page has an empty path' );

$skip = KnowledgeRules::skipList( "# demo pages\n1479\n\n/home-classic/\nhttps://example.org/Pricing-Page\n1479\n" );
check( array( 1479 ) === $skip['ids'], 'ids are read once' );
check( array( '/home-classic/', '/pricing-page/' ) === $skip['paths'], 'paths and addresses are read, comments skipped' );
check( array( 'ids' => array(), 'paths' => array() ) === KnowledgeRules::skipList( '' ), 'an empty list skips nothing' );
check( array() === KnowledgeRules::skipList( "/\nhttps://example.org/" )['paths'], 'the home page is never skipped by path' );
$many = KnowledgeRules::skipList( implode( "\n", range( 1, 400 ) ) );
check( 300 === count( $many['ids'] ), 'only the first 300 lines are read' );

check( '' === KnowledgeRules::factsBlock( "  \n " ), 'no facts, no block' );
$block = KnowledgeRules::factsBlock( "Consultation: \$150, online or in person." );
check( str_contains( $block, 'written by the site owner' ) && str_contains( $block, '$150' ), 'the facts come with a heading' );
check( mb_strlen( KnowledgeRules::factsBlock( str_repeat( 'é', 9000 ) ) ) < 8200, 'the facts are capped' );

check( 'menus' === KnowledgeRules::scope( ' Menus ' ), 'menus scope is read' );
check( 'all' === KnowledgeRules::scope( 'everything' ) && 'all' === KnowledgeRules::scope( '' ), 'anything else is all pages' );
