<?php
/**
 * Plugin Name: Dokan Locations Taxonomy
 * Plugin URI: https://yourwebsite.com
 * Description: Adds Locations taxonomy to WooCommerce products and integrates with Dokan vendor dashboard
 * Version: 1.0.0
 * Author: Your Name
 * Author URI: https://yourwebsite.com
 * License: GPL v2 or later
 * Text Domain: dokan-locations
 * Requires at least: 5.0
 * Tested up to: 6.3
 * WC requires at least: 4.0
 * WC tested up to: 8.0
 * Requires PHP: 7.4
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Check if WooCommerce and Dokan are active
if ( ! in_array( 'woocommerce/woocommerce.php', apply_filters( 'active_plugins', get_option( 'active_plugins' ) ) ) || 
     ! in_array( 'dokan-lite/dokan.php', apply_filters( 'active_plugins', get_option( 'active_plugins' ) ) ) ) {
    return;
}

class Dokan_Locations_Taxonomy {
    
    /**
     * Constructor
     */
    public function __construct() {
        add_action( 'init', array( $this, 'register_locations_taxonomy' ) );
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
        
        // Dokan integration hooks
        add_action( 'dokan_product_edit_after_main', array( $this, 'add_location_field' ) );
        add_action( 'dokan_new_product_after_main', array( $this, 'add_location_field' ) );
        add_action( 'dokan_process_product_meta', array( $this, 'save_location_field' ), 10, 2 );
        
        // Dokan REST API integration
        add_filter( 'dokan_rest_product_product_schema', array( $this, 'add_location_to_rest_api' ) );
        add_filter( 'dokan_rest_prepare_product_object', array( $this, 'handle_location_rest_data' ), 10, 2 );
        add_action( 'dokan_rest_insert_product_object', array( $this, 'update_location_via_rest' ), 10, 2 );
        
        // Dokan Vue.js form integration
        add_filter( 'dokan_product_fields', array( $this, 'add_location_to_vue_form' ) );
        
        // Vendor capabilities
        add_filter( 'dokan_get_vendor_capability_for_taxonomy', array( $this, 'allow_vendor_location_access' ), 10, 2 );
        
        // Tab integration
        add_filter( 'dokan_product_data_tabs', array( $this, 'add_location_tab' ) );
        add_action( 'dokan_product_data_panels', array( $this, 'add_location_tab_content' ) );
        
        // Admin notice for dependencies
        add_action( 'admin_notices', array( $this, 'check_dependencies' ) );
    }
    
    /**
     * Check if required plugins are active
     */
    public function check_dependencies() {
        if ( ! class_exists( 'WooCommerce' ) ) {
            echo '<div class="error"><p>' . __( 'Dokan Locations Taxonomy requires WooCommerce to be installed and active.', 'dokan-locations' ) . '</p></div>';
        }
        
        if ( ! class_exists( 'WeDevs_Dokan' ) ) {
            echo '<div class="error"><p>' . __( 'Dokan Locations Taxonomy requires Dokan to be installed and active.', 'dokan-locations' ) . '</p></div>';
        }
    }
    
    /**
     * Register Locations Taxonomy
     */
    public function register_locations_taxonomy() {
        $labels = array(
            'name'                       => _x( 'Locations', 'taxonomy general name', 'dokan-locations' ),
            'singular_name'              => _x( 'Location', 'taxonomy singular name', 'dokan-locations' ),
            'search_items'               => __( 'Search Locations', 'dokan-locations' ),
            'popular_items'              => __( 'Popular Locations', 'dokan-locations' ),
            'all_items'                  => __( 'All Locations', 'dokan-locations' ),
            'parent_item'                => __( 'Parent Location', 'dokan-locations' ),
            'parent_item_colon'          => __( 'Parent Location:', 'dokan-locations' ),
            'edit_item'                  => __( 'Edit Location', 'dokan-locations' ),
            'update_item'                => __( 'Update Location', 'dokan-locations' ),
            'add_new_item'               => __( 'Add New Location', 'dokan-locations' ),
            'new_item_name'              => __( 'New Location Name', 'dokan-locations' ),
            'separate_items_with_commas' => __( 'Separate locations with commas', 'dokan-locations' ),
            'add_or_remove_items'        => __( 'Add or remove locations', 'dokan-locations' ),
            'choose_from_most_used'      => __( 'Choose from the most used locations', 'dokan-locations' ),
            'not_found'                  => __( 'No locations found.', 'dokan-locations' ),
            'menu_name'                  => __( 'Locations', 'dokan-locations' ),
        );

        $args = array(
            'hierarchical'          => true,
            'labels'                => $labels,
            'show_ui'               => true,
            'show_admin_column'     => true,
            'query_var'             => true,
            'rewrite'               => array( 'slug' => 'location' ),
            'show_in_rest'          => true, // Important for Dokan integration
            'public'                => true,
            'show_tagcloud'         => false,
            'capabilities'          => array(
                'manage_terms' => 'manage_categories',
                'edit_terms'   => 'manage_categories',
                'delete_terms' => 'manage_categories',
                'assign_terms' => 'edit_posts',
            ),
        );

        register_taxonomy( 'locations', array('product'), $args );
    }
    
    /**
     * Add Location field to Dokan product form
     */
    public function add_location_field( $post_id ) {
        $locations = get_terms( array(
            'taxonomy' => 'locations',
            'hide_empty' => false,
        ) );
        
        if ( is_wp_error( $locations ) || empty( $locations ) ) {
            echo '<div class="dokan-form-group">';
            echo '<label class="form-label">' . __( 'Locations', 'dokan-locations' ) . '</label>';
            echo '<p class="dokan-text-muted">' . __( 'No locations available. Please contact site administrator.', 'dokan-locations' ) . '</p>';
            echo '</div>';
            return;
        }
        
        $current_locations = wp_get_post_terms( $post_id, 'locations', array( 'fields' => 'ids' ) );
        ?>
        <div class="dokan-form-group">
            <label for="product_locations" class="form-label"><?php _e( 'Locations', 'dokan-locations' ); ?></label>
            <select id="product_locations" name="product_locations[]" class="dokan-form-control" multiple="multiple" data-placeholder="<?php esc_attr_e( 'Select locations...', 'dokan-locations' ); ?>">
                <?php foreach ( $locations as $location ) : ?>
                    <option value="<?php echo esc_attr( $location->term_id ); ?>" <?php selected( in_array( $location->term_id, $current_locations ), true ); ?>>
                        <?php echo esc_html( $location->name ); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php
    }
    
    /**
     * Save Location field data
     */
    public function save_location_field( $product_id, $postdata ) {
        if ( ! dokan_is_user_seller( get_current_user_id() ) ) {
            return;
        }
        
        if ( isset( $postdata['product_locations'] ) && is_array( $postdata['product_locations'] ) ) {
            $locations = array_map( 'intval', $postdata['product_locations'] );
            wp_set_object_terms( $product_id, $locations, 'locations' );
        } else {
            wp_delete_object_term_relationships( $product_id, 'locations' );
        }
    }
    
    /**
     * Enqueue scripts for Select2
     */
    public function enqueue_scripts() {
        if ( ! dokan_is_seller_dashboard() ) {
            return;
        }
        
        wp_enqueue_script( 'select2' );
        wp_enqueue_style( 'select2' );
        
        wp_add_inline_script( 'select2', '
            jQuery(document).ready(function($) {
                function initLocationSelect2() {
                    $("#product_locations").select2({
                        width: "100%",
                        placeholder: "'. esc_js( __( 'Select locations...', 'dokan-locations' ) ) .'",
                        allowClear: true
                    });
                }
                
                initLocationSelect2();
                
                // Re-initialize when Dokan form is loaded via AJAX
                $(document).on("dokan_form_loaded", function() {
                    initLocationSelect2();
                });
            });
        ' );
    }
    
    /**
     * Add Location field to Dokan REST API
     */
    public function add_location_to_rest_api( $args ) {
        $args['location'] = array(
            'description' => __( 'Product locations', 'dokan-locations' ),
            'type'        => 'array',
            'items'       => array(
                'type' => 'integer',
            ),
            'context'     => array( 'view', 'edit' ),
        );
        return $args;
    }
    
    /**
     * Handle Location data in Dokan REST API
     */
    public function handle_location_rest_data( $data, $product ) {
        $locations = wp_get_post_terms( $product->get_id(), 'locations', array( 'fields' => 'ids' ) );
        $data['location'] = $locations;
        return $data;
    }
    
    /**
     * Update Location via REST API
     */
    public function update_location_via_rest( $product, $request ) {
        if ( isset( $request['location'] ) ) {
            $locations = array_map( 'intval', (array) $request['location'] );
            wp_set_object_terms( $product->get_id(), $locations, 'locations' );
        }
    }
    
    /**
     * Add Location field to Dokan Vue.js product form
     */
    public function add_location_to_vue_form( $fields ) {
        $locations = get_terms( array(
            'taxonomy' => 'locations',
            'hide_empty' => false,
        ) );
        
        $location_options = array();
        if ( ! is_wp_error( $locations ) && ! empty( $locations ) ) {
            foreach ( $locations as $location ) {
                $location_options[] = array(
                    'label' => $location->name,
                    'value' => (string) $location->term_id,
                );
            }
        }
        
        $fields[] = array(
            'id'          => 'locations',
            'label'       => __( 'Locations', 'dokan-locations' ),
            'type'        => 'multiselect',
            'desc_tip'    => true,
            'description' => __( 'Select product locations', 'dokan-locations' ),
            'options'     => $location_options,
            'priority'    => 25,
        );
        
        return $fields;
    }
    
    /**
     * Ensure taxonomy is visible to vendors
     */
    public function allow_vendor_location_access( $taxonomy, $user_id ) {
        if ( $taxonomy === 'locations' ) {
            return true;
        }
        return $taxonomy;
    }
    
    /**
     * Add Locations tab in Dokan product form
     */
    public function add_location_tab( $tabs ) {
        $tabs['location'] = array(
            'label'    => __( 'Location', 'dokan-locations' ),
            'target'   => 'dokan_location_data',
            'class'    => array( 'show_if_simple', 'show_if_variable', 'show_if_grouped', 'show_if_external' ),
            'priority' => 25,
        );
        return $tabs;
    }
    
    /**
     * Add Locations tab content
     */
    public function add_location_tab_content() {
        ?>
        <div id="dokan_location_data" class="panel dokan_panel panel-default">
            <div class="panel-heading">
                <span><?php _e( 'Product Location', 'dokan-locations' ); ?></span>
            </div>
            <div class="panel-body">
                <?php $this->add_location_field( get_the_ID() ); ?>
            </div>
        </div>
        <?php
    }
}

// Initialize the plugin
new Dokan_Locations_Taxonomy();

/**
 * Plugin activation hook
 */
register_activation_hook( __FILE__, 'dokan_locations_activate' );
function dokan_locations_activate() {
    // Flush rewrite rules on activation
    flush_rewrite_rules();
}

/**
 * Plugin deactivation hook
 */
register_deactivation_hook( __FILE__, 'dokan_locations_deactivate' );
function dokan_locations_deactivate() {
    // Flush rewrite rules on deactivation
    flush_rewrite_rules();
}