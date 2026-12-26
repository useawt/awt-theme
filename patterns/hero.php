<?php
/**
 * Title: AWT: Hero
 * Slug: awt/hero
 * Design system: *
 * Description: A centered hero with an eyebrow, headline, short text and a primary button. Pair it with the "Page without title" template: it has the page's main heading.
 * Categories: awt-theme-section, header
 * Keywords: hero, headline, marketing, banner
 * Block Types: core/post-content
 * Inserter: yes
 */
?>
<!-- wp:awt/section {"paddingBlock":"10","maxWidth":"content"} -->
<!-- wp:awt/hero {"version":2} -->
<!-- wp:paragraph {"className":"awt-hero__eyebrow"} -->
<p class="awt-hero__eyebrow">Accessible by default</p>
<!-- /wp:paragraph -->

<!-- wp:heading {"level":1,"className":"awt-hero__heading"} -->
<h1 class="wp-block-heading awt-hero__heading">Build accessible WordPress sites</h1>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"awt-hero__description"} -->
<p class="awt-hero__description">Carbon Design System components, paired light/dark variants, and a real accessibility commitment, all in a free, GPL-licensed theme.</p>
<!-- /wp:paragraph -->

<!-- wp:awt/inline-set -->
<!-- wp:awt/button {"text":"Get started","kind":"primary","size":"lg","href":"/contact/"} /-->
<!-- wp:awt/button {"text":"Read the docs","kind":"tertiary","size":"lg","href":"/docs/"} /-->
<!-- /wp:awt/inline-set -->
<!-- /wp:awt/hero -->
<!-- /wp:awt/section -->
