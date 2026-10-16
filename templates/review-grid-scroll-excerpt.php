<?php
if (!defined('ABSPATH')) {
    exit;
}

// Grid with scrolling review text instead of "Read more". Shares review-grid.php; included
// from TrustFusion_Free_Shortcode::render(), so all of render()'s locals are already in scope.
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
$tf_scroll_excerpt = true;
include __DIR__ . '/review-grid.php';
