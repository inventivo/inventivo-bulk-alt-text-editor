=== inventivo Bulk Alt Text Editor ===
Contributors: inventivode
Tags: alt text, accessibility, media library, images, metadata
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Find images without alt text and edit alt texts directly in a filterable Media Library list.

== Description ==

inventivo Bulk Alt Text Editor adds an Alt Text page under Media in the WordPress administration area. It lists image attachments in pages of 50 and lets authorized users edit the Media Library alt text without reloading the page.

The list includes:

* A thumbnail preview.
* The filename linked to the attachment edit screen.
* An editable alt text field with row-specific save feedback.
* A cached count of posts that contain the `wp-image-ID` class, for users who may edit posts of others.
* Filters for all images, images without alt text, and images with alt text.
* Search by filename or attachment title.
* A summary showing how many images have no alt text.

The plugin does not upload, download, rename, resize, read, or modify image files. It does not generate alt text, use AI, connect to external services, or send telemetry. Saving changes only updates the `_wp_attachment_image_alt` metadata field.

Important: An `alt` attribute written directly into post content overrides the alt text stored in the Media Library on the front end. If a saved change is not visible, check the image block or HTML in the post.

== Installation ==

1. Upload the `inventivo-bulk-alt-text-editor` folder to `/wp-content/plugins/`.
2. Activate inventivo Bulk Alt Text Editor through the Plugins screen in WordPress.
3. Open Media > Alt Text.

== Frequently Asked Questions ==

= Does the plugin modify image files? =

No. It does not read or write image file contents. Saving an alt text change only updates the `_wp_attachment_image_alt` metadata field.

= Does it generate alt text automatically? =

No. The plugin provides manual editing only. It does not derive text from filenames and does not use AI or external services.

= Why is a saved alt text not visible on a page? =

The post content can contain its own `alt` attribute. That value overrides the Media Library alt text on the front end. Edit the image block or HTML in the affected post.

= How is image usage counted? =

The plugin searches post content for the `wp-image-ID` class. Each result is cached for 12 hours and invalidated when a post containing that image is saved.

== Developer hooks ==

* `bulk_alt_text_editor_columns` filters the columns shown in the image list.
* `bulk_alt_text_editor_column_content` filters the content of a custom column.
* `bulk_alt_text_editor_views` filters the list of view links.
* `bulk_alt_text_editor_query_args` filters the image query arguments while keeping the attachment and image constraints.
* `bulk_alt_text_editor_bulk_actions` supplies optional bulk actions for selected images.
* `bulk_alt_text_editor_row_actions` supplies optional actions beneath a filename.
* `bulk_alt_text_editor_rest_sanitize_alt_text` filters a sanitized alt text before final text sanitization.
* `bulk_alt_text_editor_loaded` runs after the plugin instance has registered its hooks.
* `bulk_alt_text_editor_before_table` runs immediately before the image table is displayed.
* `bulk_alt_text_editor_after_table` runs immediately after the image table is displayed.
* `bulk_alt_text_editor_alt_text_updated` runs after an alt text has been saved successfully.
* `bulk_alt_text_editor_handle_bulk_action` receives a validated bulk action and editable image attachment IDs.

== Changelog ==

= 1.1.1 =

* A search started on a later page of the list now shows its first page of results.
* Search terms with special characters such as & or # are kept when switching between the views.
* The REST endpoint rejects alt text that is not a string instead of saving an empty text.
* The usage column is only shown to users who may edit posts of others, because it also counts their drafts.
* Developer: the search has its own form now. Fields added with bulk_alt_text_editor_before_table or bulk_alt_text_editor_after_table are no longer submitted with a new search.

= 1.1.0 =

* Developer: added filters and actions so extensions can add columns, views, row actions and bulk actions. No change for existing users.

= 1.0.1 =

* Batch image usage lookup to avoid per-row database scans.
* Preserve backslashes and quotes when saving alt text.
* Treat whitespace-only alt text as empty and accept remote image attachments by MIME type.
* Cache global image counts and invalidate usage caches when posts or attachments are deleted.

= 1.0.0 =

* Initial release.
