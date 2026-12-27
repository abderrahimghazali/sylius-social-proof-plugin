# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [2.1.0] - 2026-12-28

### Changed
- Live Viewers shows the real number of visitors on the product page instead of a generated one. "Minimum viewer count" is now the number of viewers needed before the widget shows; "maximum viewer count" is gone
- Recent Purchases and the Sales Counter only use paid orders of the current channel

### Fixed
- Widgets on the product page now connect to their Stimulus controllers (viewer polling and the counter animation never ran)
- The recent-purchases query no longer fails on strict SQL modes or PostgreSQL, and links use a product slug in the right locale
- The purchase notification is rendered once per page instead of twice on product pages
- Purchase times are sent as ISO 8601, so "x minutes ago" is correct in every timezone and in Safari
- Low Stock ignores untracked and disabled variants
- The live-viewers rate limit is per visitor instead of shared by everyone viewing a product
- Products that are disabled or outside the channel cannot be queried through the recent-purchases endpoint
- With several enabled widgets of one type, the highest priority one is used everywhere

### Removed
- Cache invalidation on checkout completion, which no longer applies now that only paid orders count; the 5 and 10 minute cache lifetimes are unchanged

## [1.0.0] - 2026-04-10

### Added
- Live Viewers widget — simulated real-time viewer count per product with configurable range and refresh interval
- Recent Purchases notification — toast, bottom bar, or top bar showing recent buyer name and city
- Sales Counter widget — shows units sold in configurable lookback period with animated count-up
- Low Stock Alert widget — urgency indicator when stock falls below threshold
- Single entity design with JSON settings per widget type
- Admin CRUD under Marketing > Social Proof with grid, create, update, delete, toggle
- Install command to seed default widget configurations
- Shop API endpoints for live viewer polling and recent purchase data
- Stimulus controllers for live polling, toast cycling, count animation, and pulse effect
- Twig hooks for product page widgets and footer notifications
- Lazy-loaded Twig extension via RuntimeExtensionInterface
- EN/FR translations
- PHPStan level 5, CI across PHP 8.2/8.3/8.4
