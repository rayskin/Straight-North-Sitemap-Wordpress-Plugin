<?php
/**
 * Plugin Name: Straight North Sitemap
 * Description: Generates a user-facing HTML sitemap. <br> Instructions: Place the [straightnorth-sitemap] shortcode on any page.
 * Version: 1.1.5
 * Author: Straight North
 * Author URI: https://www.straightnorth.com/
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * 1. Register Admin Menu and Settings
 */
add_action( 'admin_menu', 'sns_register_settings_page' );

function sns_register_settings_page() {
    add_options_page(
        'Straight North Sitemap Settings', 
        'SN Sitemap',                      
        'manage_options',                  
        'sn-html-sitemap',                 
        'sns_render_settings_page'         
    );
}

add_action( 'admin_init', 'sns_register_settings' );

function sns_register_settings() {
    // --- SECTION 1: General Configuration ---
    register_setting( 'sns_settings_group', 'sns_excluded_ids' );

    add_settings_section(
        'sns_settings_section',
        'Sitemap Exclusions',
        'sns_settings_section_cb',
        'sn-html-sitemap'
    );

    add_settings_field(
        'sns_excluded_ids_field',
        'Exclude Post/Page IDs',
        'sns_excluded_ids_field_cb',
        'sn-html-sitemap',
        'sns_settings_section'
    );

    // --- SECTION 2: Post Type Configurations ---
    add_settings_section(
        'sns_mappings_section',
        'Post Type Configurations',
        'sns_mappings_section_cb',
        'sn-html-sitemap'
    );

    // Dynamically register settings for every public post type
    $post_types = get_post_types( array( 'public' => true ), 'objects' );
    
    foreach ( $post_types as $pt ) {
        // Skip media attachments, structured data (saswp), and search-filter-widget entirely
        if ( in_array( $pt->name, array( 'attachment', 'saswp', 'search-filter-widget' ) ) ) {
            continue;
        }

        // By default, exclude post types where publicly_queryable is false (Native WP 'page' is an exception)
        if ( ! $pt->publicly_queryable && $pt->name !== 'page' ) {
            continue;
        }

        // 1. Disable Post Type Setting (Available for ALL types, including Pages)
        $disable_setting_name = 'sns_disable_' . $pt->name;
        register_setting( 'sns_settings_group', $disable_setting_name );

        add_settings_field(
            $disable_setting_name . '_field',
            '<strong>' . esc_html( $pt->labels->name ) . '</strong>: Visibility',
            'sns_cpt_disable_field_cb',
            'sn-html-sitemap',
            'sns_mappings_section',
            array( 
                'setting_name' => $disable_setting_name,
                'is_page'      => ( $pt->name === 'page' )
            )
        );

        // Standard Pages do not need Sort Order or Parent Mapping settings
        if ( $pt->name === 'page' ) {
            continue;
        }

        // 2. Sort Order Setting
        $sort_setting_name = 'sns_sort_for_' . $pt->name;
        register_setting( 'sns_settings_group', $sort_setting_name );

        add_settings_field(
            $sort_setting_name . '_field',
            '<strong>' . esc_html( $pt->labels->name ) . '</strong>: Sort Order',
            'sns_cpt_sort_field_cb',
            'sn-html-sitemap',
            'sns_mappings_section',
            array( 'setting_name' => $sort_setting_name )
        );

        // 3. Parent Page Mapping
        $parent_setting_name = 'sns_parent_for_' . $pt->name;
        register_setting( 'sns_settings_group', $parent_setting_name );

        add_settings_field(
            $parent_setting_name . '_field',
            '<strong>' . esc_html( $pt->labels->name ) . '</strong>: Parent Page',
            'sns_cpt_parent_field_cb',
            'sn-html-sitemap',
            'sns_mappings_section',
            array( 'setting_name' => $parent_setting_name )
        );
    }
}

// Callbacks for Section 1
function sns_settings_section_cb() {
    echo '<p>Enter the IDs of the pages or posts you want to hide entirely.</p>';
}

function sns_excluded_ids_field_cb() {
    $excluded_ids = get_option( 'sns_excluded_ids', '' );
    echo '<input type="text" name="sns_excluded_ids" value="' . esc_attr( $excluded_ids ) . '" class="regular-text" placeholder="e.g. 12, 45, 99" />';
    echo '<p class="description">Comma-separated list of IDs to exclude.</p>';
}

// Callbacks for Section 2
function sns_mappings_section_cb() {
    echo '<p>Configure how each content type is ordered and where it lives in the sitemap. <br><em>If a parent page is selected, those items will be nested underneath it. If left as "-- None --", they will appear in their own top-level section. Note: Standard Pages are automatically structured by their parent/child hierarchy and menu order.</em></p><hr>';
}

function sns_cpt_disable_field_cb( $args ) {
    $setting_name = $args['setting_name'];
    $checked = get_option( $setting_name, '0' );
    
    echo '<label><input type="checkbox" name="' . esc_attr( $setting_name ) . '" value="1" ' . checked( 1, $checked, false ) . ' /> Hide this entire post type from the sitemap</label>';
    
    // If it's a page, this is the last setting for this type, so we append the visual break here
    if ( ! empty( $args['is_page'] ) ) {
        echo '<br><br><hr>';
    }
}

function sns_cpt_sort_field_cb( $args ) {
    $setting_name = $args['setting_name'];
    $selected = get_option( $setting_name, 'title_asc' );
    ?>
    <select name="<?php echo esc_attr( $setting_name ); ?>">
        <option value="title_asc" <?php selected( $selected, 'title_asc' ); ?>>Title (A-Z)</option>
        <option value="date_desc" <?php selected( $selected, 'date_desc' ); ?>>Date (Newest to Oldest)</option>
        <option value="menu_order" <?php selected( $selected, 'menu_order' ); ?>>Menu Order</option>
    </select>
    <?php
}

function sns_cpt_parent_field_cb( $args ) {
    $setting_name = $args['setting_name'];
    $selected = get_option( $setting_name, '' );
    
    // Use native WP function to generate a dropdown of all pages
    $dropdown_args = array(
        'name'             => $setting_name,
        'selected'         => $selected,
        'show_option_none' => '-- None (Show as top-level section) --',
        'echo'             => 0,
    );
    echo wp_dropdown_pages( $dropdown_args );
    echo '<br><br><hr>'; // visual separator between post types
}

function sns_render_settings_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    ?>
    <div class="wrap">
        <h1>Straight North Sitemap Settings</h1>
        <form action="options.php" method="post">
            <?php
            settings_fields( 'sns_settings_group' );
            do_settings_sections( 'sn-html-sitemap' );
            submit_button( 'Save Settings' );
            ?>
        </form>
    </div>
    <?php
}

/**
 * 1.5 Register Stylesheet
 */
add_action( 'wp_enqueue_scripts', 'sns_register_plugin_styles' );

function sns_register_plugin_styles() {
    // Register the style for later use
    wp_register_style( 
        'sns-sitemap-style', 
        plugins_url( 'sns-style.css', __FILE__ ), 
        array(), 
        '1.1.5'
    );
}

/**
 * Check the robots settings for the individual item being listed.
 */
function sns_is_noindex( $post_id ) {
    if ( ! function_exists( 'the_seo_framework' ) ) {
        return false;
    }

    $seo = the_seo_framework();
    $args = array( 'id' => $post_id );
    if ( method_exists( $seo, 'robots' ) ) {
        $robots = $seo->robots()->get_generated_meta( $args, array( 'noindex' ) );
    } elseif ( method_exists( $seo, 'generate_robots_meta' ) ) {
        $robots = $seo->generate_robots_meta( $args, array( 'noindex' ) );
    } else {
        return false;
    }

    return ! empty( $robots['noindex'] );
}

/**
 * 2. Helper function to recursively build hierarchical lists
 */
function sns_build_hierarchical_list( $parent_id, $posts_by_parent, $noindex_ids = array(), $wrap = true ) {
    if ( empty( $posts_by_parent[ $parent_id ] ) ) {
        return '';
    }

    $output = '';
    foreach ( $posts_by_parent[ $parent_id ] as $post ) {
        if ( isset( $noindex_ids[ $post->ID ] ) ) {
            // Keep eligible descendants at this level when their parent is hidden.
            $output .= sns_build_hierarchical_list( $post->ID, $posts_by_parent, $noindex_ids, false );
            continue;
        }

        $output .= '<li><a href="' . esc_url( get_permalink( $post->ID ) ) . '">' . esc_html( get_the_title( $post->ID ) ) . '</a>';
        
        // Recursively look for children of this post
        $output .= sns_build_hierarchical_list( $post->ID, $posts_by_parent, $noindex_ids );
        
        $output .= '</li>';
    }
    return $wrap && $output !== '' ? '<ul class="menu-sitemap">' . $output . '</ul>' : $output;
}

/**
 * 3. Shortcode Implementation
 */
add_shortcode( 'straightnorth-sitemap', 'sns_render_sitemap_shortcode' );

function sns_render_sitemap_shortcode( $atts ) {
    // Enqueue the CSS only when the shortcode is used
    wp_enqueue_style( 'sns-sitemap-style' );

    // Format excluded IDs
    $excluded_ids_string = get_option( 'sns_excluded_ids', '' );
    $excluded_ids_array = array();
    if ( ! empty( $excluded_ids_string ) ) {
        $raw_ids = explode( ',', $excluded_ids_string );
        foreach ( $raw_ids as $id ) {
            $clean_id = intval( trim( $id ) );
            if ( $clean_id > 0 ) {
                $excluded_ids_array[] = $clean_id;
            }
        }
    }

    $post_types = get_post_types( array( 'public' => true ), 'objects' );
    
    // Buckets to organize our content before rendering
    $posts_by_parent   = array(); // Holds Pages AND any mapped CPTs
    $unmapped_cpts     = array(); // Holds CPTs that have no parent mapping
    $categorized_posts = array(); // Holds standard Posts if they have no parent mapping
    $noindex_ids       = array(); // Hidden hierarchy items that may have visible descendants
    
    foreach ( $post_types as $pt ) {
        // Skip media attachments, structured data, and search-filter widgets entirely
        if ( in_array( $pt->name, array( 'attachment', 'saswp', 'search-filter-widget' ) ) ) {
            continue;
        }

        // By default, exclude post types where publicly_queryable is false (Native WP 'page' is an exception)
        if ( ! $pt->publicly_queryable && $pt->name !== 'page' ) {
            continue;
        }

        // Check if this specific post type has been manually hidden in the settings
        $is_disabled = get_option( 'sns_disable_' . $pt->name, '0' );
        if ( $is_disabled === '1' ) {
            continue;
        }

        // Determine Sorting
        if ( $pt->name === 'page' ) {
            // Hardcode menu_order for native pages
            $orderby = 'menu_order title';
            $order   = 'ASC';
        } else {
            $sort_val = get_option( 'sns_sort_for_' . $pt->name, 'title_asc' );
            
            if ( $sort_val === 'date_desc' ) {
                $orderby = 'date';
                $order   = 'DESC';
            } elseif ( $sort_val === 'menu_order' ) {
                $orderby = 'menu_order title';
                $order   = 'ASC';
            } else {
                // Default: Title A-Z
                $orderby = 'title';
                $order   = 'ASC';
                // If hierarchical AND sorted alphabetically, use WP's native menu_order first
                if ( $pt->hierarchical ) {
                    $orderby = 'menu_order title';
                }
            }
        }

        $args = array(
            'post_type'      => $pt->name,
            'post_status'    => 'publish',
            'posts_per_page' => -1,               
            'has_password'   => false,            
            'post__not_in'   => $excluded_ids_array, 
            'orderby'        => $orderby,
            'order'          => $order
        );

        $posts_array = get_posts( $args );
        if ( empty( $posts_array ) ) {
            continue;
        }

        // Check if this post type has been mapped to a parent page in settings
        $mapped_parent_id = get_option( 'sns_parent_for_' . $pt->name, '' );
        $is_in_hierarchy = $pt->hierarchical || ! empty( $mapped_parent_id );
        foreach ( $posts_array as $key => $post ) {
            if ( ! sns_is_noindex( $post->ID ) ) {
                continue;
            }

            if ( $is_in_hierarchy ) {
                $noindex_ids[ $post->ID ] = true;
            } else {
                unset( $posts_array[ $key ] );
            }
        }
        if ( empty( $posts_array ) ) {
            continue;
        }

        if ( $pt->name === 'page' ) {
            // Pages naturally go into the hierarchy based on their real WordPress parent
            foreach ( $posts_array as $p ) {
                $posts_by_parent[ $p->post_parent ][] = $p;
            }
        } else {
            // It's a Post or Custom Post Type
            if ( ! empty( $mapped_parent_id ) ) {
                // MAPPED: Inject them into the main page hierarchy array under the selected page ID
                foreach ( $posts_array as $p ) {
                    if ( $pt->hierarchical && $p->post_parent > 0 ) {
                        // If it's a hierarchical CPT and has a natural parent, preserve its sub-level
                        $posts_by_parent[ $p->post_parent ][] = $p;
                    } else {
                        // Top level items go directly under the mapped Page
                        $posts_by_parent[ $mapped_parent_id ][] = $p;
                    }
                }
            } else {
                // UNMAPPED: Handle default isolated behavior
                if ( $pt->name === 'post' ) {
                    // Group standard posts by Category
                    foreach ( $posts_array as $p ) {
                        $categories = get_the_category( $p->ID );
                        if ( ! empty( $categories ) ) {
                            foreach ( $categories as $cat ) {
                                $categorized_posts[ $cat->name ][] = $p;
                            }
                        } else {
                            $categorized_posts['Uncategorized'][] = $p;
                        }
                    }
                    ksort( $categorized_posts ); // Always sort the category *names* alphabetically
                } else {
                    // Group Custom Post Types 
                    $unmapped_cpts[ $pt->name ] = array(
                        'label'           => $pt->labels->name,
                        'posts'           => $posts_array,
                        'is_hierarchical' => $pt->hierarchical
                    );
                }
            }
        }
    }

    // --- RENDER OUTPUT ---
    // Changed wrapper to semantic <nav> for better SEO/accessibility
    $output = '<nav class="sn-user-sitemap" aria-label="HTML Sitemap">';

    // 1. Render the main Page Hierarchy (which now recursively includes mapped CPTs/Posts)
    $pages_list = sns_build_hierarchical_list( 0, $posts_by_parent, $noindex_ids );
    if ( $pages_list !== '' ) {
        $output .= '<div class="sn-sitemap-section sn-sitemap-pages">';
        // Removed the <h3>Pages</h3> here as requested
        $output .= $pages_list;
        $output .= '</div>';
    }

    // 2. Render Unmapped Standard Posts (Fallback)
    if ( ! empty( $categorized_posts ) ) {
        $output .= '<div class="sn-sitemap-section sn-sitemap-post">';
        $output .= '<h3 class="sn-sitemap-heading">Posts</h3>';
        foreach ( $categorized_posts as $cat_name => $cat_posts ) {
            $output .= '<div class="sn-sitemap-category" style="margin-left: 20px;">';
            $output .= '<h4>' . esc_html( $cat_name ) . '</h4>';
            $output .= '<ul class="menu-sitemap">';
            foreach ( $cat_posts as $p ) {
                $output .= '<li><a href="' . esc_url( get_permalink( $p->ID ) ) . '">' . esc_html( get_the_title( $p->ID ) ) . '</a></li>';
            }
            $output .= '</ul>';
            $output .= '</div>';
        }
        $output .= '</div>';
    }

    // 3. Render Unmapped Custom Post Types (Fallback)
    foreach ( $unmapped_cpts as $pt_name => $cpt_data ) {
        if ( $cpt_data['is_hierarchical'] ) {
            // Treat unmapped hierarchical CPTs as their own independent tree
            $cpt_by_parent = array();
            foreach ( $cpt_data['posts'] as $p ) {
                $cpt_by_parent[ $p->post_parent ][] = $p;
            }
            $cpt_list = sns_build_hierarchical_list( 0, $cpt_by_parent, $noindex_ids );
            if ( $cpt_list === '' ) {
                continue;
            }
        } else {
            // Standard flat list for non-hierarchical CPTs
            $cpt_list = '<ul class="menu-sitemap">';
            foreach ( $cpt_data['posts'] as $p ) {
                $cpt_list .= '<li><a href="' . esc_url( get_permalink( $p->ID ) ) . '">' . esc_html( get_the_title( $p->ID ) ) . '</a></li>';
            }
            $cpt_list .= '</ul>';
        }

        $output .= '<div class="sn-sitemap-section sn-sitemap-' . esc_attr( $pt_name ) . '">';
        $output .= '<h3 class="sn-sitemap-heading">' . esc_html( $cpt_data['label'] ) . '</h3>';
        $output .= $cpt_list;
        $output .= '</div>';
    }

    $output .= '</nav>'; // Close main semantic wrapper

    return $output;
}
