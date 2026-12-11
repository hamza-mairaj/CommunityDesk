# White label

Agencies and businesses can present the help desk as their own product. Everything below is set in **Help desk, Settings, Branding** by a help desk admin, no code needed.

## Settings

| Setting | Key | Where it shows |
| --- | --- | --- |
| Logo | `logo_id` | Admin app header, support page (when switched on) and the top of every email. Picked from the media library |
| Show the logo on the support page | `portal_logo` | Above the `[communitydesk]` portal |
| Product name | `product_name` | Admin app header and browser title. Default "Help desk" |
| Accent color | `accent_color` | Buttons, links, active tabs and highlights in the admin app and on the support page, plus the top border and links of emails. Lighter tints are derived from it |
| Admin menu label | `menu_label` | The WordPress admin menu. Default "Tickets" |
| Admin menu icon | `menu_icon` | A [dashicon](https://developer.wordpress.org/resource/dashicons/) name such as `dashicons-sos`, or the URL of a 20 by 20 pixel image |
| Email footer | `email_footer` | Small text below every email, such as a company address. The brand name is used when empty |
| Plugin name in the plugins list | `plugin_name` | Plugins screen |
| Plugin description in the plugins list | `plugin_description` | Plugins screen |
| Hide the plugin author and links | `hide_author` | Plugins screen |

The brand name, sender name and sender email in the **Emails** section of Settings complete the picture. Every email template can be rewritten on the **Email templates** screen.

The three plugins list settings are only shown to, and only saved for, users who can activate plugins.

Empty fields keep the default, so clearing a field undoes it.

## Forcing a brand with code

The `communitydesk_settings` filter runs every time settings are read. Use it to lock the brand for every site you manage, for example from a must use plugin on a multisite network. Values set this way win over the Settings screen.

```php
add_filter( 'communitydesk_settings', function ( $settings ) {
	return array_merge( $settings, array(
		'product_name' => 'Acme Support',
		'menu_label'   => 'Support',
		'menu_icon'    => 'dashicons-sos',
		'accent_color' => '#7c3aed',
		'email_footer' => "Acme Inc\n1 Main Street, Springfield",
		'plugin_name'  => 'Acme Support',
		'hide_author'  => 1,
	) );
} );
```

For a logo that is not in the media library, use `communitydesk_logo_url`:

```php
add_filter( 'communitydesk_logo_url', function () {
	return 'https://cdn.example.com/acme-logo.png';
} );
```

## Going further

| Want to change | Use |
| --- | --- |
| The whole email design | `communitydesk_email_html`, see [php-hooks.md](php-hooks.md#communitydesk_email_html-filter) |
| Status names customers see | `communitydesk_portal_statuses` |
| Status and priority names agents see | `communitydesk_statuses`, `communitydesk_priorities` |
| Text on the support page | Translate the `communitydesk` text domain, for example with Loco Translate |
| Support page layout | `communitydesk_portal_before`, `communitydesk_portal_after` and the CSS variables below |

## CSS variables

The support page is wrapped in `.cdesk-public` and the admin app in `.cdesk`. Override these variables in your theme to restyle without fighting specificity.

| Support page | Admin app | |
| --- | --- | --- |
| `--cdesk-accent` | `--accent` | Main color |
| `--cdesk-accent-soft` | `--accent-soft` | Light tint for highlights |
| `--cdesk-border` | `--border` | Borders |
| `--cdesk-text` | `--text` | Text |
| `--cdesk-muted` | `--muted` | Secondary text |

```css
.cdesk-public {
	--cdesk-accent: #0f766e;
	--cdesk-border: #d6d3d1;
}
```
