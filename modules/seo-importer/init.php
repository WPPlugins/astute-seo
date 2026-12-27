<?php
/**
 * SEO Importer module — bootstrap.
 *
 * Loads importer files and registers the AJAX migration action.
 *
 * @package Astute_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/importers/yoast.php';
require_once __DIR__ . '/importers/rankmath.php';
require_once __DIR__ . '/importers/aioseo.php';
require_once __DIR__ . '/admin.php';
