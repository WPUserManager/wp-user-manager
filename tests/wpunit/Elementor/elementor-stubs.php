<?php
/**
 * Minimal stand-in for Elementor's widget base class, so WPUM's widget classes can be
 * loaded in tests without Elementor installed. Only used when Elementor isn't loaded.
 */

namespace Elementor;

if ( ! class_exists( '\Elementor\Widget_Base' ) ) {
	/**
	 * Stub of \Elementor\Widget_Base.
	 */
	abstract class Widget_Base {
	}
}

if ( ! class_exists( '\Elementor\Controls_Manager' ) ) {
	/**
	 * Stub of \Elementor\Controls_Manager, with the constants WPUM's widgets and
	 * ElementorRestrictionControlsTest use.
	 */
	class Controls_Manager {
		const TAB_CONTENT = 'content';
		const SELECT      = 'select';
		const SELECT2     = 'select2';
		const SWITCHER    = 'switcher';
		const TEXT        = 'text';
		const NUMBER      = 'number';
	}
}
