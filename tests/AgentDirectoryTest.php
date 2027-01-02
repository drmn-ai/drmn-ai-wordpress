<?php
declare(strict_types=1);

use DoormanAi\Core\AgentDirectory;

$client = 'https://agent.example/poppy/agent.json';

// Redirect URIs a client metadata document may list (spec 4.1).
check( AgentDirectory::allowedRedirect( 'https://agent.example/callback', $client ), 'HTTPS redirect on the client_id domain is allowed' );
check( ! AgentDirectory::allowedRedirect( 'https://evil.example/callback', $client ), 'redirect on another domain is refused' );
check( ! AgentDirectory::allowedRedirect( 'https://sub.agent.example/callback', $client ), 'redirect on a subdomain is refused' );
check( ! AgentDirectory::allowedRedirect( 'http://agent.example/callback', $client ), 'plain HTTP redirect is refused' );
check( ! AgentDirectory::allowedRedirect( 'https://agent.example/callback#x', $client ), 'redirect with a fragment is refused' );
check( AgentDirectory::allowedRedirect( 'http://127.0.0.1:5000/cb', $client ), 'IPv4 loopback redirect is allowed' );
check( AgentDirectory::allowedRedirect( 'http://[::1]/cb', $client ), 'IPv6 loopback redirect is allowed' );
check( ! AgentDirectory::allowedRedirect( 'http://localhost:5000/cb', $client ), 'localhost by name is refused (RFC 8252 section 8.3)' );

// Matching a redirect_uri at the authorization endpoint (spec 4.2).
$registered = array( 'https://agent.example/callback', 'http://127.0.0.1/cb' );
check( AgentDirectory::redirectMatches( 'https://agent.example/callback', $registered ), 'exact match' );
check( ! AgentDirectory::redirectMatches( 'https://agent.example/callback/', $registered ), 'trailing slash is another URI' );
check( ! AgentDirectory::redirectMatches( 'https://agent.example/callback?x=1', $registered ), 'added query is another URI' );
check( ! AgentDirectory::redirectMatches( 'https://AGENT.example/callback', $registered ), 'compared character for character' );
check( AgentDirectory::redirectMatches( 'http://127.0.0.1:49152/cb', $registered ), 'loopback matches on any port' );
check( ! AgentDirectory::redirectMatches( 'http://127.0.0.1:49152/other', $registered ), 'loopback path must match' );
check( ! AgentDirectory::redirectMatches( 'http://127.0.0.1.evil.example/cb', $registered ), 'loopback look-alike host is refused' );
check( AgentDirectory::isBlocked( (string) AgentDirectory::httpsHost( 'https://agent.test./client.json' ), array( 'agent.test' ) ), 'a trailing dot does not escape a block' );
check( AgentDirectory::isBlocked( 'agent.test', array( 'Agent.Test.:443' ) ), 'a block entry is compared without case, trailing dot or default port' );
check( AgentDirectory::isBlocked( (string) AgentDirectory::httpsHost( 'https://agent.test.:8443/c' ), array( 'agent.test:8443' ) ), 'a non-default port keeps its own block' );
check( ! AgentDirectory::isBlocked( 'agent.test:8443', array( 'agent.test' ) ), 'a block on one port leaves another port alone' );
check( ! AgentDirectory::isBlocked( 'other.test', array( 'agent.test', '' ) ), 'other agents are still accepted' );
