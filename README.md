# Site Announcements

A WordPress plugin for the Swedish Institute Continuing Education site. It shows a popup announcement on all site pages. Administrators and Shop Managers can turn it on or off, add a title and rich text message, and set an automatic end date.

## Install

Download the repository ZIP from GitHub and upload it on **Plugins > Add New > Upload Plugin**. You can also copy this repository into `wp-content/plugins/site-announcements`.

## Updates

The plugin checks the latest public GitHub release through the GitHub API. New versions appear in **Dashboard > Updates** and on the Plugins screen. The plugin header and `Update URI` point to this repository, so WordPress does not check WordPress.org for updates.

The updater uses a `.zip` asset attached to the GitHub release first. If the release has no ZIP asset, it uses the `site-announcements.zip` file in the release tag. Release data is cached for six hours. Click **Check Again** on the Updates screen to clear the release cache.

## Release steps

1. Change `Version` in `site-announcements.php` and `SITE_ANNOUNCEMENTS_VERSION` to the new version.
2. Build `site-announcements.zip` with the plugin files inside a top-level `site-announcements/` folder.
3. Commit the changed files and `site-announcements.zip`.
4. Create a public GitHub release with a tag such as `v1.1.1` and add release notes.
5. Optionally attach `site-announcements.zip` to the release.

## Settings

- Capability: `manage_site_announcements`
- Option: `site_announcements_settings`
- REST endpoint: `/wp-json/site-announcements/v1/current`
