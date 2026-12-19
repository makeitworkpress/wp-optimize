# wp-optimize
The WP Optimize class provides a wrapper to optimize WordPress and remove unnecessary or unwanted functions and scripts.

WP Optimize is maintained by [Make it WorkPress](https://makeitwork.press/scripts/wp-optimize/).
## Usage
Include the WP Optimize class in your plugin, theme or child theme file by requiring or autoloading the given file. You can read more about autoloading in [the readme of wp-autoload](https://github.com/makeitworkpress/wp-autoload). 

The class is located in ``src/Optimize.php`` and uses the namespace ``MakeitWorkPress\WP_Optimize``. The ``composer.json`` of this package defines the
package name ``makeitworkpress/wp-optimize`` and maps this namespace to the ``src`` folder (PSR-4), so the class is autoloaded when you include the package through composer.

### Requirements
* PHP 7.1 or higher.
* WordPress. The ``defer_JS`` optimisation requires WordPress 6.3 or higher, which introduced script loading strategies. On older versions, it does nothing.

### Choose your optimisations 
Determine which optimizations to run by setting an array of optimisations.
A true value will execute the given optimisation. Only the boolean ``true`` enables an optimisation, so values such as ``1`` or ``'yes'`` do not.
Your array is merged with the defaults below, so optimisations which are enabled by default have to be set to ``false`` explicitly to disable them.

Currently, the class defaults to the following optimisations:

    $optimisations = [
        'block_external_HTTP'       => false, // Blocks all requests made through the WordPress HTTP API on the front end, including those of WordPress itself and of plugins.
        'defer_CSS'                 => false, // Defers all enqueued styles (and their dependencies) using the loadCSS function from the Filament Group, with a noscript fallback.
        'defer_JS'                  => false, // Defers all external scripts that are not deferred or async yet, using the WordPress loading strategy (WordPress 6.3+). Scripts with inline scripts after them, or dependents that can't be deferred, stay blocking.
        'disable_comments'          => false, // Disables the comments functionality and removes it from the admin menu.
        'disable_block_styling'    => false, // Removes default Gutenberg block styling
        'disable_embed'             => false, // Removes the script files that are enqueued by the WordPress media embed system.
        'disable_emoji'             => true,  // Removes the scripts that are enqueued for displaying emojis.
        'disable_feeds'             => false, // Removes the feed links from the head section and disables all feeds.
        'disable_heartbeat'         => false, // Unregisters the heartbeat script in the admin and on the front end, which is usually responsible for autosaves.
        'disable_jquery'            => false, // Removes the default jQuery script.
        'disable_jquery_migrate'    => true,  // Removes the jQuery Migrate script.
        'disable_rest_api'          => false, // Removes the REST API links and header and denies REST API requests from visitors who are not logged in. See the notes below.
        'disable_RSD'               => true,  // Removes the RSD link in the head section of the site.
        'disable_shortlinks'        => true,  // Removes the shortlinks in the head section of the site. 
        'disable_theme_editor'      => false, // Disables the file editor for themes and plugins                    
        'disable_version_numbers'   => true,  // Removes the version trail in enqueued scripts and styles.           
        'disable_WLW_manifest'      => true,  // Removes the WLW Manifest links in the head section of the site.
        'disable_WP_version'        => true,  // Removes the WP version from the head section of the site.           
        'disable_XMLRPC'            => true,  // Disables the xmlrpc functionality.
        'jquery_to_footer'          => true,  // Moves the registered jQuery script to the footer, keeping its version. Scripts in the header depending on jQuery keep it in the header.
        'limit_comments_JS'         => true,  // Limits the JS for comments only to singular entities
        'limit_revisions'           => true,  // Limits the number of revisions to 5 (lower limits are kept)
        'remove_comments_style'     => true,  // Removes the .recentcomments a{display:inline !important;padding:0 !important;margin:0 !important;} styling
        'slow_heartbeat'            => true   // Slows the heartbeat down to one per minute
    ];

### Create instance
Create a new instance of the WP_Optimize class with your optimisations array as arguments.

    $optimize = new MakeitWorkPress\WP_Optimize\Optimize($optimisations);

All optimisations are set up within the constructor. Create the instance early, for example directly in your ``functions.php`` or main plugin file,
before the WordPress hooks used by the optimisations have fired.

### Example
The following example keeps most defaults, but also defers scripts, disables comments and keeps jQuery in the header:

```php
$optimize = new MakeitWorkPress\WP_Optimize\Optimize( [
    'defer_JS'          => true,
    'disable_comments'  => true,
    'jquery_to_footer'  => false
] );
```

### Notes on the optimisations
Only the keys listed above are used. Unknown keys are ignored.

* ``block_external_HTTP``: returns an error for every request through the WordPress HTTP API (``pre_http_request``) when not in the admin, so requests to your own site are blocked as well.
* ``defer_CSS``: dequeues all styles that are enqueued on ``wp_enqueue_scripts`` (up to priority 9999) and loads them in ``wp_head`` with loadCSS. Dependencies are loaded before the styles depending on them,
the ``style_loader_src`` filter is applied to their urls and attached inline styles are printed as well. Conditional styles and styles without a source are not deferred. Not applied in the customizer preview.
* ``defer_JS``: adds the ``defer`` loading strategy to all registered scripts with a source that have no loading strategy yet, just before the scripts in the head and footer are printed.
WordPress then only defers scripts when it is safe to do so. Not applied in the admin or the customizer preview.
* ``disable_block_styling``: dequeues the ``wp-block-library``, ``wp-block-library-theme`` and ``wc-block-style`` styles on the front end.
* ``disable_comments``: closes comments and pings, removes comment and trackback support from all post types, and removes the comments menu from the admin menu and admin bar.
When loaded in the admin, it also sets the ``default_comment_status`` option to ``closed``. This option is stored in the database, so it stays closed if you disable this optimisation later.
* ``disable_embed``: deregisters the ``wp-embed`` script on the front end and removes the oEmbed discovery links, the oEmbed host JavaScript, the oEmbed REST route and the oEmbed result filter, and turns off oEmbed auto discovery.
* ``disable_emoji``: removes the emoji detection script (front end and admin), the emoji styles (``print_emoji_styles`` and, since WordPress 6.4, ``wp_enqueue_emoji_styles``), the emoji scripts and styles in embeds, the emoji conversion in feeds and emails, and the ``wpemoji`` TinyMCE plugin.
* ``disable_feeds``: removes the feed links and stops each feed request with the message "Feed disabled by WP Optimize.".
* ``disable_jquery``: deregisters ``jquery`` and ``jquery-core`` on the front end. Scripts depending on jQuery can break.
* ``disable_jquery_migrate``: removes ``jquery-migrate`` from the dependencies of ``jquery``, on the front end and in the admin.
* ``disable_rest_api``: removes the REST API and oEmbed discovery links and the REST link header, disables JSONP, and returns a 401 error (through the ``rest_authentication_errors`` filter) for every REST API request
from a visitor who is not logged in. Logged-in users keep access, because the block editor and many admin screens need it. As this may break plugins that use the REST API on the front end, using it is not recommended.
* ``disable_theme_editor``: defines ``DISALLOW_FILE_EDIT`` as ``true`` if it is not defined yet, which disables the theme and plugin file editors.
* ``disable_version_numbers``: removes the ``ver`` query argument from the urls of scripts and styles, through the ``script_loader_src`` and ``style_loader_src`` filters (priority 9999).
* ``disable_XMLRPC``: returns ``false`` for the ``xmlrpc_enabled`` filter and the ``enable_xmlrpc`` option, and removes the ``X-Pingback`` header and the pingback methods.
When loaded in the admin, it also sets the ``default_ping_status`` option to ``closed``, which is stored in the database.
* ``jquery_to_footer``: moves ``jquery``, ``jquery-core`` and ``jquery-migrate`` to the footer and enqueues ``jquery`` on every front end page.
* ``limit_comments_JS``: only enqueues the ``comment-reply`` script on singular pages with threaded comments enabled, comments open and at least one comment, and dequeues it elsewhere.
* ``limit_revisions``: limits the revisions to keep to 5, through the ``wp_revisions_to_keep`` filter. A lower limit is kept, and an unlimited number is reduced to 5.
Only applied if ``WP_POST_REVISIONS`` is defined, and not ``false`` or ``0``, when the class is instantiated.
* ``slow_heartbeat``: sets the interval of the heartbeat to 60 seconds through the ``heartbeat_settings`` filter.

### Public methods and properties
| Method or property | Description |
| --- | --- |
| ``__construct( array $optimizations = [] )`` | Merges the given optimisations with the defaults and runs the enabled optimisations. |
| ``$styles`` | The styles that are deferred by ``defer_CSS``. |
| ``disable_feeds_hook()`` | Callback for the feed actions of ``disable_feeds``, which stops the request. |
| ``disable_version_numbers_hook( $target_url )`` | Callback for ``disable_version_numbers``, which removes the ``ver`` query argument from a url. Values that are not a string are returned as is. |

### Hooks
WP Optimize does not add any filters or actions of its own. Within ``defer_CSS``, it applies the WordPress ``style_loader_src`` filter to the url of each deferred style,
so filters on this hook (such as those of ``disable_version_numbers``) apply to deferred styles as well.
