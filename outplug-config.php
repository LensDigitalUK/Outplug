<?php
/**
 * OutPlug Configuration
 *
 * This optional file allows you to override default settings without editing the main plugin.
 * Return an associative array with any of the following keys:
 *
 * - 'stale_months' (int)   : Number of months before a plugin is marked stale.
 * - 'send_emails' (bool)   : Whether to send email alerts to the WordPress admin.
 * - 'debug' (bool)         : Whether debug logging is enabled (logs to PHP error log).
 *
 * Example:
 * return [
 *     'stale_months' => 3,
 *     'send_emails'  => true,
 *     'debug'        => true,
 * ];
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Prevent direct access.
}

return [
	// Plugins not updated for this many months will be flagged as stale.
	'stale_months' => 6,

	// Send email alerts when stale plugins are detected.
	'send_emails' => false,

	// Enable debug logging to the PHP error log (optional).
	'debug' => false,
];