=== VK Link Target Controller ===
Contributors: vektor-inc,kurudrive,dswebstudio,bizvektor,nc30,catherine8007,rickaddison7634,sysbird,una9,mypacecreator
Donate link:
Tags: redirection,link,recent posts,list,page,post
Requires at least: 5.3
Tested up to: 7.2
Stable tag: 1.11.1
License: GPL2
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Redirect your visitors to another page than the post content when they click on the post title.

== Description ==

= Plugin presentation =

VK Link Target Controller enables to redirect your visitors to another page than the post content when they click on the post title that displays on the Recent Posts list or the Archives Page.

= Example of use =

Let's say you have a new product for sale on eBay or Etsy.
You find it annoying to write a complete post entry on your blog (or WordPress powered website) to explain you have a new product to sell there and would like your visitors to access directly the product page.

With VK Link Target Controller your visitors will access directly that product page when clicking on the post title.
Fast redirection to the product you want to sell!.

= GitHub repository =

VK Link Target Controller official repository on GitHub.
[https://github.com/vektor-inc/vk-link-target-controller](https://github.com/vektor-inc/vk-link-target-controller)
Latest plugin version is always on GitHub.

== Installation ==

= Installation and default settings =

1. Install the plugin and activate it like other WordPress plugins.
2. Go to VK Link Target Controller settings screen (`Settings > Link Target Controller`).
3. Select the post types where you want to use VK Link Target Controller.

Notes:

* By default **none of your post types are selected**
* VK Link Target Controller supports custom post types

= Add a link for redirection =

VK Link Target Controller adds a meta box to your posts edit screen under the main content editing area.
If you need a redirection for this post just fill in the field with the destination url.

VK Link Target Controller supports both

* external links like `http://bizvektor.com/en/` (will link to `http://bizvektor.com/en/`)
* internal links like `/theme-documentation/bizvektor-quick-start/` (will link to `http://thisdomain.com/theme-documentation/bizvektor-quick-start/`)

For external (or absolute) urls both http:// and trailing slash are optional.
For internal (relative) urls you need to add a slash "/" at the beginning as shown on example above (see also Screenshots).

If you want the link to open in a new window then check the corresponding option.

= Let AI read and change the redirect settings =

On WordPress 6.9 or later with VK AI Connector, AI can read and change the redirect URL and the new window option. Changing them is not allowed until you turn it on in the AI permission settings on your profile screen. VK AI Connector is not required to use the other features of this plugin.

== Frequently Asked Questions ==

= Are custom post types supported? =

Yes.

= Where do I add my link? =

You can add your link for redirection on the post edit screen.
Just look for the "URL to redirect to" section under the main edit screen.

= What are the options for the link? =

The plugin supports both external and internal links.
You can choose to open the links in a new window if you need.
Please refer to the Installation tab or the Screenshots tab for more information.

= Can I add URLs with non-Latin characters? =

VK Link Target Controller supports Japanese in URLs so probably you can add other non-Latin characters too.

= My link won't open on a new window. =

VK Link Target Controller adds a filter on the `the_permalink()` WordPress function, which means the redirection won't work if your theme uses another function, for example `get_permalink()` to display the links.
In order to have the link opened in a new window VK Link Target Controller needs a theme with the post id as class on the `<a>` parent element.

Your theme probably has it if it follows the WordPress Theme recommendations.

Example A:
`
<div class="post-item post-block front-page-list post-<?php the_ID(); ?>" id="post-<?php the_ID(); ?>">
	<a href="<?php the_permalink(); ?>">
 		<?php the_title(); ?>
	</a>
</div>
`

Example B:
`
<div class="<?php echo esc_attr( implode( ' ', get_post_class() ) ); ?>" id="post-<?php the_ID(); ?>">
    <a href="<?php the_permalink(); ?>">
        <?php the_title(); ?>
    </a>
</div>
`
get_post_class() returns a value that includes the post ID.

= Any chance to get the plugin translated in my language? =

For now the plugin is available in English and Japanese only.
But we have a .pot file available so feel free to translate it in your language if you have some time.

= What happens to my data if I delete the plugin? =

Leave 'Delete data when the plugin is deleted' unchecked under Settings > Link Target Controller to keep your data (default). To delete your data, check this option, save the changes, and then delete the plugin.

Warning: The link target URLs and open-in-a-new-window settings for posts on this site, and this plugin's settings, will be permanently deleted and cannot be restored. Posts themselves and their content are not deleted. This setting applies only to this site, including on multisite networks; each site's setting is respected independently.

== Screenshots ==

1. Localisation for VK Link Target Controller settings page.
2. VK Link Target Controller settings page. Choose the post types where the plugin should be activated.
3. An absolute url to an external link with open the link in a separate window option selected (both http:// and trailing slash are optional).
4. A relative url that refer to a page of your website: **note slash "/" at the beginning**.

== Changelog ==

* [ New Feature ] Added abilities that let AI read and change the redirect URL settings through VK AI Connector (WordPress 6.9 or later).

= 1.11.1 =
* [ Security Fix ] Updated vektor-inc/vk-admin from 0.8.1 to 0.8.3 so that the logo, menu, news lists and banners on the settings page and dashboard are sanitized before output.
* [ Other ] Updated "Tested up to" to WordPress 7.2.

= 1.11.0 =
* [ Spec Change ] Plugin deletion now keeps data by default; an optional setting allows permanent data deletion per site.

= 1.10.6 =
* [ Bug Fix ] Fixed an issue where deleting the plugin on a multisite network left post meta and settings behind on subsites other than the one where the deletion was performed.
* [ Bug Fix ] Fixed an issue where the internal link search dialog opened from the redirect URL panel in the block editor could not be closed until the page was reloaded.
* [ Bug Fix ] Fixed an issue where the "Search internal link" button in the redirect URL panel of the block editor was displayed in English on Japanese sites.
* [ Bug Fix ] Fixed an issue in the classic editor where opening and updating a post could change a redirect URL containing percent-encoded components (such as `%3A`) or `+`. The URL field now displays the stored URL without decoding it.
* [ Bug Fix ] Fixed an issue where `&` in redirect URLs saved in the classic editor was displayed as `&#038;` in the block editor panel.
* [ Bug Fix ] Fixed an issue where the "View" link in the admin posts list pointed to the redirect URL instead of the post page for posts with a redirect URL set.
* [ Bug Fix ] Fixed an issue on sites installed in a subdirectory (home URL with a path such as /blog) where opening a post whose redirect URL is a relative path (such as /about/) directly sent visitors to the domain root instead of the subdirectory. If you have saved a redirect URL with the subdirectory included (such as /blog/about/) on such a site, change it to the path from the site home (such as /about/); otherwise the post now redirects to /blog/blog/about/, the same destination the title link in post lists already pointed to.
* [ Bug Fix ] Fixed an issue where `the_permalink()` called without an argument printed the post URL instead of the redirect URL, breaking theme features that read the link such as PDF icons.

= 1.10.5 =
* [ Bug Fix ] Fixed an issue where redirect URLs delivered via Ajax kept HTML-encoded ampersands ( &#038; ), breaking external URLs with multiple query parameters.
* [ Bug Fix ] Fixed an issue on PHP 8.0 or earlier where redirect URLs containing single quotes were left partially HTML-encoded, resulting in broken links.

= 1.10.4 =
* [ Other ] Updated "Tested up to" to 7.1, verified against the WordPress 7.1 release candidate.

= 1.10.3 =
* [ Other ] Corrected "Tested up to" from 7.1 to 7.0, matching the WordPress versions actually verified in CI (the 7.1 core tag was not yet available for testing).

= 1.10.2 =
* [ Bug Fix ] Fixed an undefined array key PHP warning on PHP 8.x when the nonce field is absent from the post save request.
* [ Bug Fix ] Fixed an issue on the settings screen where styles and scripts could fail to update due to caching after an update, and an issue where the left side navigation could be cut off when notices were displayed.
* [ Security Fix ] Fixed an issue where the AJAX link target endpoint (`action=ids`) could expose link settings for non-published posts (e.g. drafts) to unauthenticated users. The query now explicitly limits results to published posts.

= 1.10.1 =
* [ Bug Fix ] Fixed an issue where the redirect URL could not be saved, displayed, or updated on custom post types. The fix covers CPTs registered later by other plugins (e.g. CPT UI, ExUnit), CPTs with a customized `capability_type` (e.g. a CPT using `edit_sites` instead of `edit_posts`), and CPTs that do not declare `custom-fields` post_type support.

= 1.10.0 =
* [ Spec Change ] Rename option key from 'custom-post-types' to 'vk_ltc_custom_post_types' to avoid conflicts with other plugins. Existing data is automatically migrated. Added fallback to legacy key for frontend requests before admin_init migration runs.
* [ Add Function ] Show an edit link next to post titles for logged-in users who have edit permission, when a redirect URL is set on the post.
* [ New Feature ] Clean up plugin-specific data (post meta and options) from the database when the plugin is deleted.
* [ Other ] Fix incorrect sample code in plugin description (class attribute is required, not id).

= 1.9.0 =
* [ Specification change ] Migrate meta box to block editor native sidebar panel for WordPress 7.0 RTC (Real-Time Collaboration) compatibility.

= 1.8.1 =
* [ Other ] Add back compatibility flag to meta box for WordPress 7.0 RTC support.

= 1.8.0 =
* [ Add Function ] Add internal link search with WordPress standard link dialog.

= 1.7.10 =
 [ Bug fix ] Avoid PHP warning when current post is not available (e.g. comment edit screen).

= 1.7.9 =
 [ Other ] Update Readme

= 1.7.8 =
 [ Bug fix ] Fix fatal error on setting screen.

= 1.7.7 =
* [ Other ] change version only ( change WordPress.org banner ).
* [ Bug fix ] Fix the issue where URL retrieval sometimes fails.

= 1.7.6 =
* [ Bug fix ] Handle links other than the_permalink.

= 1.7.5 =
* [ Other ] Delete unnecessary files

= 1.7.4 =
* [ Bug fix ] Fixed an issue that occurred in a PHP 8.0 or higher environment.
* [ Bug fix ] Fixed an issue where the feature to open in a new window did not work.

= 1.7.2 =
* [ Other ] Update admin settingpage library 2.6.0

= 1.7.1 =
* [ Other ] Update admin settingpage library 2.5.0

= 1.7.0 =
* [ Other ] Update admin settingpage library 2.4.0

= 1.6.4 =
* Fix default setting from all off to all on.

= 1.6.3 =
* Fix Screenshots

= 1.6.0 =
* Add setting link

= 1.5.4 =
* Update VK Admin Library

= 1.5.3 =
* Update VK Admin Library

= 1.5.2 =
* Update VK Admin Library

= 1.5.1 =
* Update VK Admin Library

= 1.2 =
* Support link to the file.

= 1.1 =
* Support post type "page".

= 1.0 =
* Publication on WordPress.org
* Stable version.

== Upgrade Notice ==

= 1.0.1 =
* [ bug fix ] Remove robots noindex,nofollow from front-page header.
