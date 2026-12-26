<?php
/**
 * Title: AWT page: Documentation index
 * Slug: awt/page-docs-index
 * Design system: *
 * Description: A starter documentation home page with cards linking to each section. Pair it with the "Page without title" template: it has the page's main heading.
 * Categories: awt-theme-section
 * Keywords: page, docs, documentation, knowledge base
 * Block Types: core/post-content
 * Inserter: yes
 */
?>
<!-- wp:awt/section {"paddingBlock":"09","maxWidth":"content"} -->
<!-- wp:heading {"level":1} -->
<h1 class="wp-block-heading">Documentation</h1>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>Pick a topic to get started. Each section is grouped by what you're trying to do: explore by task, not by component.</p>
<!-- /wp:paragraph -->

<!-- wp:columns -->
<div class="wp-block-columns"><!-- wp:column -->
<div class="wp-block-column"><!-- wp:awt/tile {"variant":"clickable","href":"/docs/getting-started"} -->
<!-- wp:heading {"fontSize":"heading-04"} -->
<h2 class="wp-block-heading has-heading-04-font-size">Getting started</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>Install, activate, pick a style variation, configure your first pages.</p>
<!-- /wp:paragraph -->
<!-- /wp:awt/tile --></div>
<!-- /wp:column -->

<!-- wp:column -->
<div class="wp-block-column"><!-- wp:awt/tile {"variant":"clickable","href":"/docs/blocks"} -->
<!-- wp:heading {"fontSize":"heading-04"} -->
<h2 class="wp-block-heading has-heading-04-font-size">Block reference</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>Every block, its attributes, and authoring tips. Searchable index.</p>
<!-- /wp:paragraph -->
<!-- /wp:awt/tile --></div>
<!-- /wp:column -->

<!-- wp:column -->
<div class="wp-block-column"><!-- wp:awt/tile {"variant":"clickable","href":"/docs/patterns"} -->
<!-- wp:heading {"fontSize":"heading-04"} -->
<h2 class="wp-block-heading has-heading-04-font-size">Patterns</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>Pre-composed page sections. Drop-in starters for hero, pricing, contact.</p>
<!-- /wp:paragraph -->
<!-- /wp:awt/tile --></div>
<!-- /wp:column --></div>
<!-- /wp:columns -->
<!-- /wp:awt/section -->
