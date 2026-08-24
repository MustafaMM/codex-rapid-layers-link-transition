<?php
/**
 * Plugin Name: Codex Rapid Layers Link Transition for Elementor
 * Description: Adds an opt-in rapid image-layer page transition to ordinary linked Elementor elements.
 * Version: 1.1.0
 * Author: Codex
 * Text Domain: codex-rapid-layers-link-transition
 * Requires at least: 6.2
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CRLT_Rapid_Layers_Link_Transition {
	const VERSION     = '1.1.0';
	const OPTION_KEY  = 'crlt_enabled';
	const ARRIVAL_KEY = 'crlt:arrival:v1';

	/** @var array<int,bool> */
	private $injected_stacks = array();

	public function __construct() {
		add_action( 'plugins_loaded', array( $this, 'bootstrap' ) );
	}

	public function bootstrap() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ), 20 );
		add_action( 'wp_head', array( $this, 'print_arrival_guard' ), 1 );

		if ( did_action( 'elementor/loaded' ) ) {
			$this->register_elementor_hooks();
		} else {
			add_action( 'elementor/loaded', array( $this, 'register_elementor_hooks' ) );
		}
	}

	public function register_elementor_hooks() {
		add_action( 'elementor/element/after_section_end', array( $this, 'inject_controls' ), 20, 3 );
		add_action( 'elementor/frontend/before_render', array( $this, 'add_frontend_attributes' ) );
	}

	public function enqueue_assets() {
		if ( is_admin() ) {
			return;
		}

		wp_enqueue_style(
			'crlt-rapid-layers',
			plugin_dir_url( __FILE__ ) . 'assets/css/rapid-layers.css',
			array(),
			self::VERSION
		);

		wp_enqueue_script(
			'crlt-rapid-layers',
			plugin_dir_url( __FILE__ ) . 'assets/js/rapid-layers.js',
			array(),
			self::VERSION,
			true
		);
	}

	public function print_arrival_guard() {
		if ( is_admin() ) {
			return;
		}
		?>
		<script id="crlt-arrival-guard">(function(){try{var raw=sessionStorage.getItem('<?php echo esc_js( self::ARRIVAL_KEY ); ?>');if(!raw){return;}var data=JSON.parse(raw);if(data&&data.timestamp&&Date.now()-data.timestamp<15000){if(data.config&&/^#[0-9a-f]{3,8}$/i.test(data.config.background||'')){document.documentElement.style.setProperty('--crlt-arrival-background',data.config.background);}var images=data.config&&Array.isArray(data.config.images)?data.config.images:[];var last=images.length?images[images.length-1]:'';if(last&&/^(https?:|\/)/i.test(last)){document.documentElement.style.setProperty('--crlt-arrival-image','url("'+String(last).replace(/["\\]/g,'\\$&')+'")');}document.documentElement.classList.add('crlt-arriving');}}catch(e){}})();</script>
		<style id="crlt-arrival-guard-style">html.crlt-arriving::before{content:"";position:fixed;inset:0;background-color:var(--crlt-arrival-background,#111214);background-image:var(--crlt-arrival-image,none);background-position:center;background-repeat:no-repeat;background-size:cover;z-index:2147482990;pointer-events:none}</style>
		<?php
	}

	/**
	 * Inject one Advanced-tab control section into Elementor elements.
	 *
	 * @param \Elementor\Controls_Stack $element    Elementor controls stack.
	 * @param string                    $section_id Current section ID.
	 * @param array                     $args       Section arguments.
	 */
	public function inject_controls( $element, $section_id, $args ) {
		unset( $section_id, $args );

		if ( ! class_exists( '\\Elementor\\Controls_Manager' ) || ! is_object( $element ) ) {
			return;
		}

		$type = method_exists( $element, 'get_type' ) ? $element->get_type() : '';
		if ( ! in_array( $type, array( 'widget', 'container', 'section', 'column' ), true ) ) {
			return;
		}

		$stack_id = function_exists( 'spl_object_id' ) ? spl_object_id( $element ) : crc32( get_class( $element ) . ':' . $element->get_name() );
		if ( isset( $this->injected_stacks[ $stack_id ] ) ) {
			return;
		}
		$this->injected_stacks[ $stack_id ] = true;

		$element->start_controls_section(
			'crlt_transition_section',
			array(
				'label' => esc_html__( 'Rapid Layers Transition', 'codex-rapid-layers-link-transition' ),
				'tab'   => \Elementor\Controls_Manager::TAB_ADVANCED,
			)
		);

		$element->add_control(
			self::OPTION_KEY,
			array(
				'label'        => esc_html__( 'Enable on this linked element', 'codex-rapid-layers-link-transition' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'On', 'codex-rapid-layers-link-transition' ),
				'label_off'    => esc_html__( 'Off', 'codex-rapid-layers-link-transition' ),
				'return_value' => 'yes',
				'default'      => '',
				'description'  => esc_html__( 'The element must contain a normal link. Modifier-clicks, downloads, email, telephone and anchor links keep their native behavior.', 'codex-rapid-layers-link-transition' ),
			)
		);

		$element->add_control(
			'crlt_images',
			array(
				'label'       => esc_html__( 'Rapid image sequence', 'codex-rapid-layers-link-transition' ),
				'type'        => \Elementor\Controls_Manager::GALLERY,
				'default'     => array(),
				'show_label'  => true,
				'description' => esc_html__( 'Choose and order the images. If left empty, the built-in demonstration sequence is used.', 'codex-rapid-layers-link-transition' ),
				'condition'   => array( self::OPTION_KEY => 'yes' ),
			)
		);

		$element->add_control(
			'crlt_hold_image',
			array(
				'label'       => esc_html__( 'Longer-hold image (optional)', 'codex-rapid-layers-link-transition' ),
				'type'        => \Elementor\Controls_Manager::MEDIA,
				'default'     => array( 'url' => '' ),
				'description' => esc_html__( 'Only one image can be selected. It is moved to the final position. When empty, the last gallery image becomes the longer-hold image.', 'codex-rapid-layers-link-transition' ),
				'condition'   => array( self::OPTION_KEY => 'yes' ),
			)
		);

		$element->add_control(
			'crlt_stagger_ms',
			array(
				'label'       => esc_html__( 'Next image delay (ms)', 'codex-rapid-layers-link-transition' ),
				'type'      => \Elementor\Controls_Manager::NUMBER,
				'min'       => 60,
				'max'       => 400,
				'step'      => 5,
				'default'   => 130,
				'description' => esc_html__( 'The next image begins before the previous image has finished sliding, which creates the uneven horizontal bands.', 'codex-rapid-layers-link-transition' ),
				'condition' => array( self::OPTION_KEY => 'yes' ),
			)
		);

		$element->add_control(
			'crlt_slide_ms',
			array(
				'label'     => esc_html__( 'Image slide duration (ms)', 'codex-rapid-layers-link-transition' ),
				'type'      => \Elementor\Controls_Manager::NUMBER,
				'min'       => 350,
				'max'       => 1200,
				'step'      => 10,
				'default'   => 650,
				'condition' => array( self::OPTION_KEY => 'yes' ),
			)
		);

		$element->add_control(
			'crlt_final_hold_ms',
			array(
				'label'     => esc_html__( 'Final full-screen hold (ms)', 'codex-rapid-layers-link-transition' ),
				'type'      => \Elementor\Controls_Manager::NUMBER,
				'min'       => 400,
				'max'       => 1800,
				'step'      => 10,
				'default'   => 900,
				'condition' => array( self::OPTION_KEY => 'yes' ),
			)
		);

		$element->add_control(
			'crlt_background',
			array(
				'label'     => esc_html__( 'Transition background', 'codex-rapid-layers-link-transition' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'default'   => '#111214',
				'condition' => array( self::OPTION_KEY => 'yes' ),
			)
		);

		$element->add_control(
			'crlt_destination_reveal',
			array(
				'label'        => esc_html__( 'Reveal on destination page', 'codex-rapid-layers-link-transition' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'codex-rapid-layers-link-transition' ),
				'label_off'    => esc_html__( 'No', 'codex-rapid-layers-link-transition' ),
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => esc_html__( 'Available for same-site links. External websites receive the outgoing animation only.', 'codex-rapid-layers-link-transition' ),
				'condition'    => array( self::OPTION_KEY => 'yes' ),
			)
		);

		$element->end_controls_section();
	}

	/**
	 * Add scoped transition data to enabled Elementor wrappers.
	 *
	 * @param \Elementor\Element_Base $element Elementor element.
	 */
	public function add_frontend_attributes( $element ) {
		if ( ! is_object( $element ) || ! method_exists( $element, 'get_settings_for_display' ) ) {
			return;
		}

		$settings = $element->get_settings_for_display();
		if ( empty( $settings[ self::OPTION_KEY ] ) || 'yes' !== $settings[ self::OPTION_KEY ] ) {
			return;
		}

		$images = $this->extract_gallery_urls( isset( $settings['crlt_images'] ) ? $settings['crlt_images'] : array() );
		if ( empty( $images ) ) {
			$images = $this->demo_urls();
		}

		$hold_url = $this->extract_media_url( isset( $settings['crlt_hold_image'] ) ? $settings['crlt_hold_image'] : array() );
		if ( $hold_url ) {
			$images = array_values(
				array_filter(
					$images,
					function ( $url ) use ( $hold_url ) {
						return $url !== $hold_url;
					}
				)
			);
			$images[] = $hold_url;
		} else {
			$hold_url = end( $images );
			reset( $images );
		}

		$config = array(
			'images'            => array_values( array_slice( $images, 0, 24 ) ),
			'holdImage'         => $hold_url,
			'staggerMs'         => $this->clamp_int( isset( $settings['crlt_stagger_ms'] ) ? $settings['crlt_stagger_ms'] : 130, 60, 400 ),
			'slideMs'           => $this->clamp_int( isset( $settings['crlt_slide_ms'] ) ? $settings['crlt_slide_ms'] : 650, 350, 1200 ),
			'holdMs'            => $this->clamp_int( isset( $settings['crlt_final_hold_ms'] ) ? $settings['crlt_final_hold_ms'] : 900, 400, 1800 ),
			'background'        => ! empty( $settings['crlt_background'] ) ? sanitize_hex_color( $settings['crlt_background'] ) : '#111214',
			'destinationReveal' => ! isset( $settings['crlt_destination_reveal'] ) || 'yes' === $settings['crlt_destination_reveal'],
		);

		$element->add_render_attribute(
			'_wrapper',
			array(
				'class'     => 'crlt-enabled',
				'data-crlt' => wp_json_encode( $config ),
			)
		);
	}

	private function extract_gallery_urls( $gallery ) {
		$urls = array();
		if ( ! is_array( $gallery ) ) {
			return $urls;
		}

		foreach ( $gallery as $image ) {
			$url = $this->extract_media_url( $image );
			if ( $url && ! in_array( $url, $urls, true ) ) {
				$urls[] = $url;
			}
		}

		return $urls;
	}

	private function extract_media_url( $image ) {
		if ( ! is_array( $image ) ) {
			return '';
		}

		if ( ! empty( $image['url'] ) ) {
			return esc_url_raw( $image['url'] );
		}

		if ( ! empty( $image['id'] ) ) {
			$url = wp_get_attachment_image_url( absint( $image['id'] ), 'full' );
			return $url ? esc_url_raw( $url ) : '';
		}

		return '';
	}

	private function demo_urls() {
		$urls = array();
		for ( $index = 1; $index <= 8; $index++ ) {
			$urls[] = plugin_dir_url( __FILE__ ) . 'assets/demo/' . str_pad( (string) $index, 2, '0', STR_PAD_LEFT ) . '.svg';
		}
		return $urls;
	}

	private function clamp_int( $value, $min, $max ) {
		return max( $min, min( $max, absint( $value ) ) );
	}
}

new CRLT_Rapid_Layers_Link_Transition();
