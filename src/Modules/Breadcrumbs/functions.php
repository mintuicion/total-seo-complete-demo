<?php
defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'tseo_breadcrumbs' ) ) {
	/** Template function: echo tseo_breadcrumbs(); */
	function tseo_breadcrumbs(): string {
		return \TotalSEO\Modules\Breadcrumbs\Breadcrumbs::render();
	}
}
