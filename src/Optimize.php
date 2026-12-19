<?php
/**
 * Class wrapper for removing unnecessary WordPress functions
 *
 * @author Make it WorkPress, https://www.makeitworkpress.com
 */
namespace MakeitWorkPress\WP_Optimize;
use WP_Error as WP_Error;

defined( 'ABSPATH' ) or die( 'Go eat veggies!' );

class Optimize {
         
    /**
     * Holds the configurations for the optimizations
     * 
     * @var array
     * @access private
     */
    private $optimize = [];

    /**
     * Holds styles that are deferred
     * @var array
     * @access public
     */
    public $styles = [];
            
    /** 
     * Constructor
     *
     * @param array $optimize The optimalizations to conduct
     */
    public function __construct( array $optimizations = [] ) {

        $defaults =  [
            'block_external_HTTP'       => false,
            'defer_CSS'                 => false,
            'defer_JS'                  => false,
            'disable_comments'          => false,
            'disable_block_styling'     => false,
            'disable_embed'             => false,
            'disable_emoji'             => true,
            'disable_feeds'             => false,
            'disable_heartbeat'         => false,
            'disable_jquery'            => false,
            'disable_jquery_migrate'    => true,
            'disable_rest_api'          => false,
            'disable_RSD'               => true,
            'disable_shortlinks'        => true,  
            'disable_theme_editor'      => false,                     
            'disable_version_numbers'   => true,            
            'disable_WLW_manifest'      => true,
            'disable_WP_version'        => true,            
            'disable_XMLRPC'            => true,
            'jquery_to_footer'          => true,
            'limit_comments_JS'         => true,
            'limit_revisions'           => true,
            'remove_comments_style'     => true,
            'slow_heartbeat'            => true
        ];
        
        // Only known optimizations are kept, so a configuration key can never call another (private) method
        $this->optimize = array_intersect_key( wp_parse_args($optimizations, $defaults), $defaults );
        $this->optimize();

    }
    
    /**
     * Hit it! Runs eachs of the functions if enabled
     */
    private function optimize(): void {
        foreach($this->optimize as $key => $value) {
            if( $value === true && is_callable([$this, $key]) ) {
                $this->$key();
            }  
        } 
    }
    
    /**
     * Block plugins to connect to external http's
     */  
    private function block_external_HTTP(): void {
        if( ! is_admin() ) {
            add_filter( 'pre_http_request', function() {
                return new WP_Error('http_request_failed', __('Request blocked by WP Optimize.', 'wp-optimize'));    
            }, 100 );
        }
    }

    /**
     * Defers all CSS using loadCSS from the Filament Group. Thanks dudes and dudettes!
     */
    private function defer_CSS(): void {
        
        // Rewrite our object context
        $object = $this;
        
        // Dequeue our CSS and save our styles. Conditional styles and styles without a source (such as inline styles) are not deferred.
        add_action( 'wp_enqueue_scripts', function() use( $object ) {

            // Bail out if we are uzing the customizer preview
            if( is_customize_preview() ) {
                return;
            }            
            
            global $wp_styles;

            if( ! $wp_styles instanceof \WP_Styles ) {
                return;
            }
            
            // Save the queued styles, including all (nested) dependencies, which are placed before the styles depending on them
            $handles = [];
            foreach( $wp_styles->queue as $handle ) {
                $object->collect_style_handles( $wp_styles, $handle, $handles );
            }

            foreach( $handles as $handle ) {
                $style = $wp_styles->registered[$handle];

                if( ! empty($style->extra['conditional']) || ! is_string($style->src) || ! $style->src ) {
                    continue;
                }

                $object->styles[] = $style;
            }
            
            // Remove duplicate values
            $object->styles = array_unique( $object->styles, SORT_REGULAR );

            // Dequeue styles and their dependencies and mark them as done, so they are not printed twice by styles that are not deferred
            foreach( $object->styles as $style ) {
                wp_dequeue_style($style->handle);

                if( ! in_array($style->handle, $wp_styles->done, true) ) {
                    $wp_styles->done[] = $style->handle;
                }
            }            
            
        }, 9999);        
        
        // Load our CSS using loadCSS
        add_action( 'wp_head', function() use( $object ) {

            // Bail out if we are uzing the customizer preview
            if( is_customize_preview() || ! $object->styles ) {
                return;
            }

            global $wp_styles;
         
            $script     = 'function loadCSS(a,b,c,d){"use strict";var e=window.document.createElement("link"),f=b||window.document.getElementsByTagName("script")[0],g=window.document.styleSheets;return e.rel="stylesheet",e.href=a,e.media="only x",d&&(e.onload=d),f.parentNode.insertBefore(e,f),e.onloadcssdefined=function(b){for(var c,d=0;d<g.length;d++)g[d].href&&g[d].href.indexOf(a)>-1&&(c=!0);c?b():setTimeout(function(){e.onloadcssdefined(b)})},e.onloadcssdefined(function(){e.media=c||"all"}),e}';
            $noscript   = '';

            foreach( $object->styles as $style ) { 

                $src    = $object->get_style_src( $style );
                $media  = is_string($style->args) && $style->args ? $style->args : 'all';

                if( ! $src ) {
                    continue;
                }

                // Values are JSON encoded (with tags encoded) so they can not break out of the script
                $script    .= 'loadCSS(' . wp_json_encode( esc_url_raw($src), JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ) . ', "", ' . wp_json_encode( $media, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ) . ');';
                $noscript  .= '<link rel="stylesheet" href="' . esc_url($src) . '" media="' . esc_attr($media) . '" />';
            }
            
            echo '<script>' . $script . '</script>';
            echo '<noscript>' . $noscript . '</noscript>';

            // Inline styles that are attached to deferred styles
            if( $wp_styles instanceof \WP_Styles ) {
                foreach( $object->styles as $style ) {
                    $wp_styles->print_inline_style( $style->handle );
                }
            }
            
        }, 9999);
        
    }

    /**
     * Collects a style handle and its (nested) dependencies, with dependencies first
     *
     * @param \WP_Styles    $wp_styles  The styles object
     * @param string        $handle     The style handle
     * @param array         $handles    The collected handles
     * @param array         $trail      The handles that are being resolved, preventing circular dependencies
     */
    private function collect_style_handles( \WP_Styles $wp_styles, $handle, array &$handles, array $trail = [] ): void {

        if( ! is_string($handle) || ! isset($wp_styles->registered[$handle]) || in_array($handle, $handles, true) || in_array($handle, $trail, true) ) {
            return;
        }

        $trail[] = $handle;

        foreach( (array) $wp_styles->registered[$handle]->deps as $dependency ) {
            $this->collect_style_handles( $wp_styles, $dependency, $handles, $trail );
        }

        $handles[] = $handle;

    }

    /**
     * Retrieves the full source url of a style, in the same manner as WordPress does
     *
     * @param   object $style The registered style
     * @return  string The source
     */
    private function get_style_src( $style ): string {

        global $wp_styles;

        $src = $style->src;

        // Local assets, but not protocol relative urls
        if( ! preg_match('#^(https?:)?//#i', $src) ) {
            $src = site_url() . $src;
        }

        // Add the version, which is required for cache busting
        if( $style->ver !== null ) {
            $default = $wp_styles instanceof \WP_Styles ? $wp_styles->default_version : false;
            $version = $style->ver ? $style->ver : $default;

            if( $version ) {
                $src = add_query_arg( 'ver', $version, $src );
            }
        }

        $src = apply_filters( 'style_loader_src', $src, $style->handle );

        return is_string($src) ? $src : '';

    }    
    
    /**
     * Defers all JS, using the defer loading strategy of WordPress (6.3+).
     * WordPress only defers scripts when it is safe: scripts with inline scripts that run after them,
     * or with dependents that can't be deferred, are kept blocking. This prevents errors from inline scripts
     * that run before the scripts they depend on, such as the translations on the login page.
     */
    private function defer_JS(): void {

        // Defered JS breaks the customizer or the Gutenberg Editor, hence we skip it here
        if( is_customize_preview() || is_admin() ) {
            return;
        }

        $defer = function() {
            $wp_scripts = wp_scripts();

            // Loading strategies are supported since WordPress 6.3
            if( ! method_exists($wp_scripts, 'get_inline_script_data') ) {
                return;
            }

            foreach( $wp_scripts->registered as $handle => $script ) {
                // Only external scripts without a strategy (defer or async) yet
                if( empty($script->src) || $wp_scripts->get_data($handle, 'strategy') ) {
                    continue;
                }

                $wp_scripts->add_data( $handle, 'strategy', 'defer' );
            }
        };

        // Just before the scripts in the head and footer are printed, so scripts that are registered later are included as well
        add_action( 'wp_print_scripts', $defer, PHP_INT_MAX );
        add_action( 'wp_print_footer_scripts', $defer, 1 );
    } 
    
    /**
     * Disables block styling
     */
    private function disable_block_styling(): void {
        add_action('wp_enqueue_scripts', function() {
            wp_dequeue_style( 'wp-block-library' );
            wp_dequeue_style( 'wp-block-library-theme' );
            wp_dequeue_style( 'wc-block-style' );
        }, 100);
    }
    
    /**
     * Disables the support and appearance of comments
     */  
    private function disable_comments(): void {
        
        // by default, comments are closed.
        if( is_admin() ) {
            update_option( 'default_comment_status', 'closed' ); 
        }
        
        // Closes plugins
        add_filter( 'comments_open', '__return_false', 20, 2 );
        add_filter( 'pings_open', '__return_false', 20, 2 );
        
        // Disables admin support for post types and menus
        add_action( 'admin_init', function() {
            
            $post_types     = get_post_types();
            
            foreach($post_types as $post_type) {
                if (post_type_supports($post_type, 'comments') ) {
                    remove_post_type_support($post_type, 'comments');
                    remove_post_type_support($post_type, 'trackbacks');
                }
            }
            
        }); 
        
        // Removes menu in left dashboard meun
        add_action( 'admin_menu', function() {
            remove_menu_page('edit-comments.php');
        } );
        
        // Removes comment menu from admin bar
        add_action( 'wp_before_admin_bar_render', function() {
            global $wp_admin_bar;
            if( is_object($wp_admin_bar) && method_exists($wp_admin_bar, 'remove_menu') ) {
                $wp_admin_bar->remove_menu('comments');
            }
        } );              
        
    }
    
    
    /**
     * Removes the Embed Javascript and References        
     */    
    private function disable_embed(): void {

        add_action( 'wp_enqueue_scripts', function() {
            wp_deregister_script('wp-embed');
        }, 100 );

        add_action( 'init', function() {
        
            // Removes the oEmbed JavaScript.
            remove_action( 'wp_head', 'wp_oembed_add_host_js' ); 

            // Removes the oEmbed discovery links.
            remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );        

            // Remove the oEmbed route for the REST API epoint.
            remove_action( 'rest_api_init', 'wp_oembed_register_route' );

            // Disables oEmbed auto discovery.
            remove_filter( 'oembed_dataparse', 'wp_filter_oembed_result', 10 );
            
            // Turn off oEmbed auto discovery.
            add_filter( 'embed_oembed_discover', '__return_false' );            
            
        });
        
    }     
    
    /**
     * Disables the access to Rest API for visitors who are not logged in.
     * Logged-in users keep access, because the block editor and many admin screens depend on it.
     * Breaks a lot (such as plugins that use the REST API on the front-end), so not really recommended to use.
     */
    private function disable_rest_api(): void {
        
        // Remove the references to the JSON api
        remove_action( 'wp_head', 'rest_output_link_wp_head', 10 );
        remove_action( 'wp_head', 'wp_oembed_add_discovery_links', 10 );
        remove_action( 'rest_api_init', 'wp_oembed_register_route' );
        add_filter( 'embed_oembed_discover', '__return_false' );
        remove_filter( 'oembed_dataparse', 'wp_filter_oembed_result', 10 );
        remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
        remove_action( 'wp_head', 'wp_oembed_add_host_js' );
        remove_action( 'template_redirect', 'rest_output_link_header', 11, 0 );


        // Disable JSONP
        add_filter('rest_jsonp_enabled', '__return_false');

        // Deny requests from visitors who are not logged in. The rest_enabled filter is deprecated since WordPress 4.7
        add_filter( 'rest_authentication_errors', function( $result ) {
            if( ! empty($result) || is_user_logged_in() ) {
                return $result;
            }
            return new \WP_Error( 'rest_disabled', __('The REST API is disabled by WP Optimize.', 'wp-optimize'), ['status' => rest_authorization_required_code()] );
        }, 99 );
        
    }     
         
    /**
     * Removes WP Emoji
     */
    private function disable_emoji(): void {
        remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
        remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
        remove_action( 'admin_print_styles', 'print_emoji_styles' );
        remove_action( 'wp_print_styles', 'print_emoji_styles' );
        remove_action( 'embed_head', 'print_emoji_detection_script' );

        // WordPress 6.4+ enqueues the emoji styles instead of printing them
        remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
        remove_action( 'admin_enqueue_scripts', 'wp_enqueue_emoji_styles' );
        remove_action( 'enqueue_embed_scripts', 'wp_enqueue_emoji_styles' );
        remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
        remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
        remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
        
        /**
         * Removes Emoji from the TinyMCE Editor
         *
         * @param array $plugins The plugins hooked onto the TinyMCE Editor
         */
        add_filter( 'tiny_mce_plugins', function( $plugins ) {
            if ( ! is_array($plugins) ) {
                return array();
            }
            return array_diff($plugins, array('wpemoji'));            
        }, 10, 1 );       
    }    
      
    /**
     * Removes links to RSS feeds
     */
    private function disable_feeds(): void {        
        remove_action( 'wp_head', 'feed_links_extra', 3 ); 
        remove_action( 'wp_head', 'feed_links', 2 );   
        add_action( 'do_feed', array($this, 'disable_feeds_hook'), 1 );
        add_action( 'do_feed_rdf', array($this, 'disable_feeds_hook'), 1 );
        add_action( 'do_feed_rss', array($this, 'disable_feeds_hook'), 1 );
        add_action( 'do_feed_rss2', array($this, 'disable_feeds_hook'), 1 );
        add_action( 'do_feed_atom', array($this, 'disable_feeds_hook'), 1 );        
    }  
    
    /**
     * Removes the actual feed links
     */
    public function disable_feeds_hook(): void {
        wp_die( '<p>' . esc_html__('Feed disabled by WP Optimize.', 'wp-optimize') . '</p>' );
    }
    
    /**
     * Removes the WP Heartbeat Api. Caution: this disables the autosave functionality 
     */
    private function disable_heartbeat(): void {
        $deregister = function() {
            wp_deregister_script('heartbeat');    
        };
        add_action('admin_enqueue_scripts', $deregister);
        add_action('wp_enqueue_scripts', $deregister);
    }
    
    /**
     * Deregisters jQuery.
     */    
    private function disable_jquery(): void {
        add_action( 'wp_enqueue_scripts', function() {
            wp_deregister_script('jquery');
            wp_deregister_script('jquery-core');
        }, 100 );
    }     

    /**
     * Deregisters jQuery Migrate by removing the dependency.
     */    
    private function disable_jquery_migrate(): void {

        add_action( 'wp_default_scripts', function( $scripts ) {
            if( ! empty($scripts->registered['jquery']) && is_array($scripts->registered['jquery']->deps) ) {
                $scripts->registered['jquery']->deps = array_values( array_diff( $scripts->registered['jquery']->deps, array( 'jquery-migrate' ) ) );
            }
        } );

    }
  
    /**
     * Disables RSD Links, used by pingbacks
     */
    private function disable_RSD(): void { 
        remove_action('wp_head', 'rsd_link'); 
    }     
    
    /**
     * Removes the WP Shortlink 
     */
    private function disable_shortlinks(): void { 
        remove_action( 'wp_head', 'wp_shortlink_wp_head', 10, 0 );        
    } 
    
    /**
     * Disables the theme and plugin editor
     */
    private function disable_theme_editor(): void {
        if ( ! defined('DISALLOW_FILE_EDIT') ) {
            define( 'DISALLOW_FILE_EDIT', true );
        }        
    }
    
    /**
     * Removes the version hook on scripts and styles
     *
     * @uses MT_WP_Optimize::no_scripts_styles_version_hook
     */
    private function disable_version_numbers(): void {
        add_filter( 'style_loader_src', array($this, 'disable_version_numbers_hook'), 9999 );
        add_filter( 'script_loader_src', array($this, 'disable_version_numbers_hook'), 9999 ); 
    }
    
    /**
     * Removes version numbers from scripts and styles. 
     * The absence of version numbers increases the likelyhood of scripts and styles being cached.
     *
     * @param string $target_url The url of the script
     * @return string $target_url The modified target url. Values that are not a string are returned as is.
     */
    public function disable_version_numbers_hook( $target_url = '' ) {
        
        if( is_string($target_url) && strpos( $target_url, 'ver=' ) !== false ) {
            $target_url = remove_query_arg( 'ver', $target_url );
        }
        
        return $target_url;
        
    }
    
    /**
     * Removes WLW manifest bloat
     */
    private function disable_WLW_manifest(): void {
        remove_action('wp_head', 'wlwmanifest_link');   
    }   
       
    /**
     * Removes the WP Version as generated by WP
     */
    private function disable_WP_version(): void {
        remove_action( 'wp_head', 'wp_generator' ); 
        add_filter( 'the_generator', '__return_null' ); 
    }  
    
    /**
     * Disables XML RPC. Warning, makes some functions unavailable!
     */
    private function disable_XMLRPC(): void {
        
        if( is_admin() ) {
            update_option( 'default_ping_status', 'closed' ); // Might do something else here to reduce our queries  
        }
        
        add_filter( 'xmlrpc_enabled', '__return_false' ); 
        add_filter( 'pre_update_option_enable_xmlrpc', '__return_false' );
        add_filter( 'pre_option_enable_xmlrpc', '__return_zero' );       
        
        /**
         * Unsets xmlrpc headers
         *
         * @param array $headers The array of wp headers    
         */
        add_filter( 'wp_headers', function( $headers ) {
            if( isset( $headers['X-Pingback'] ) ) {
                unset( $headers['X-Pingback'] );
            }
            return $headers;              
        }, 10, 1 );
        
        /**
         * Unsets xmlr methods for pingbacks
         *
         * @param array $methods The array of xmlrpc methods
         */ 
        add_filter( 'xmlrpc_methods', function( $methods ) {
            unset( $methods['pingback.ping'] );
            unset( $methods['pingback.extensions.getPingbacks'] );
            return $methods;
        }, 10, 1  );
        
    }    

    /**
     * Puts jquery inside the footer, keeping the registered jQuery version and its dependencies.
     * Scripts in the header that depend on jQuery will still load jQuery in the header.
     */
    private function jquery_to_footer(): void {
        add_action( 'wp_enqueue_scripts', function() {
            foreach( ['jquery', 'jquery-core', 'jquery-migrate'] as $handle ) {
                if( wp_script_is($handle, 'registered') ) {
                    wp_script_add_data( $handle, 'group', 1 );
                }
            }
            wp_enqueue_script( 'jquery' );           
        } );    
    }

    /**
     * Limits the comment reply JS to the places where it's needed
     */
    private function limit_comments_JS(): void {
        
        add_action('wp_print_scripts', function() {
            if(is_singular() && (get_option('thread_comments') == 1) && comments_open() && get_comments_number() ) {
                wp_enqueue_script('comment-reply');     
            } else {
                wp_dequeue_script('comment-reply');
            }           
        }, 100);

    }
    
    /**
     * Limits post revisions
     */
    private function limit_revisions(): void {

        if( defined('WP_POST_REVISIONS') && (WP_POST_REVISIONS != false) ) {
            add_filter( 'wp_revisions_to_keep', function( $num, $post ) {
                $num = (int) $num;
                return $num < 0 || $num > 5 ? 5 : $num; // Never increases a lower limit
            }, 10, 2 );
        } 

    }

    /**
     * Removes the styling added to the header for recent comments
     */
    private function remove_comments_style(): void {    
        add_filter( 'show_recent_comments_widget_style', '__return_false' );
        add_action( 'widgets_init', function() {
            global $wp_widget_factory;
            if( isset($wp_widget_factory->widgets['WP_Widget_Recent_Comments']) ) {
                remove_action( 'wp_head', [$wp_widget_factory->widgets['WP_Widget_Recent_Comments'], 'recent_comments_style'] );
            }
        });  
    }  

    /**
     * Slows heartbeat to 1 minute
     */
    private function slow_heartbeat(): void {
        
        add_filter( 'heartbeat_settings', function($settings) {
            $settings['interval'] = 60; 
            return $settings;
        } );

    }    
      
}