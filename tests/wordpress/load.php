<?php
/**
 * One page load of the test WordPress: loading it runs drmn.ai's move from Open Concierge
 * (plugins_loaded) and its table check (init), as a visitor's request would.
 */
require $argv[1] . '/wp-load.php';
echo 'loaded';
