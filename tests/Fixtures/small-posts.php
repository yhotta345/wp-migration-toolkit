<?php
/**
 * Small, fictional fixture data set used by integration tests and the README examples.
 *
 * "{{home}}" is replaced with home_url() (without trailing slash) when seeding.
 * Only reserved example domains are used.
 *
 * @package MigrationToolkit
 */

return array(
	'shortcodes'      => array(
		'post_type'    => 'post',
		'post_status'  => 'publish',
		'post_title'   => 'Fixture: shortcodes',
		'post_content' => <<<'HTML'
<p>[wmt_button url="https://www.example.org/buy" label='Buy "now"']</p>
<p>[old_button color="red"]Click[/old_button]</p>
<p>[old_gallery ids="1,2,3" /]</p>
[old_tabs][old_tab title="One"]First[/old_tab][old_tab title="Two"]Second[/old_tab][/old_tabs]
<p>Escaped: [[old_button]] and [[wmt_button]]</p>
<pre>[old_button]inside pre[/old_button]</pre>
<p><code>[wmt_button]</code></p>
<p>See [the docs](https://www.example.com/docs), footnote [1] and [Note: plain brackets].</p>
<!-- [old_button] inside an HTML comment -->
HTML
		,
	),
	'blocks'          => array(
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'Fixture: nested blocks',
		'post_content' => <<<'HTML'
<!-- wp:heading -->
<h2 class="wp-block-heading">Fixture heading</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>Intro with a <a href="/about/">relative link</a>.</p>
<!-- /wp:paragraph -->

<!-- wp:group {"layout":{"type":"constrained"}} -->
<div class="wp-block-group"><!-- wp:columns -->
<div class="wp-block-columns"><!-- wp:column -->
<div class="wp-block-column"><!-- wp:paragraph -->
<p>Nested paragraph</p>
<!-- /wp:paragraph -->

<!-- wp:legacy-theme/box {"url":"https://json-only.example.net/"} -->
<div class="legacy-box">Legacy box</div>
<!-- /wp:legacy-theme/box --></div>
<!-- /wp:column -->

<!-- wp:column -->
<div class="wp-block-column"><!-- wp:image {"id":1} -->
<figure class="wp-block-image"><img src="https://old.example.com/wp-content/uploads/hero.jpg" alt=""/></figure>
<!-- /wp:image -->

<!-- wp:wmt-demo/notice /--></div>
<!-- /wp:column --></div>
<!-- /wp:columns --></div>
<!-- /wp:group -->

<!-- wp:block {"ref":999999} /-->

<!-- wp:legacy-theme/box /-->
HTML
		,
	),
	'urls'            => array(
		'post_type'    => 'post',
		'post_status'  => 'publish',
		'post_title'   => 'Fixture: URL references',
		'post_content' => <<<'HTML'
<p><a href="{{home}}/internal-page/">Internal</a>
<a href="https://www.example.org/page?utm_source=newsletter#top">External with query</a>
<a href="HTTPS://OLD.Example.com/legacy/">Old domain, upper case</a>
<a href="https://old.example.com:8443/port/">Old domain with port</a>
<a href="//cdn.example.net/library/">Protocol-relative</a>
<a href="https://user:secret-password@private.example.net/path?token=abc123#frag">Credentials</a>
<a href="https://www.example.org/search?a=1&amp;b=2">Entity in query</a>
<a href="relative/path.html">Path-relative</a>
<a href="mailto:info@example.com">Mail</a> <a href="tel:+1-555-0100">Phone</a>
<a href="javascript:void(0)">Script</a> <a href="#section">Fragment</a>
<a href="">Empty</a> <a href>No value</a> <a href="http://">Malformed</a>
<a href="https://sub.old.example.com/">Subdomain</a></p>
<p><img src="https://old.example.com/images/a.jpg" srcset="https://old.example.com/images/a-300.jpg 300w, https://old.example.com/images/a-600.jpg 600w, https://res.example.net/w_100,h_50/c.jpg 2x" alt="">
<img src="data:image/png;base64,AAAA" alt=""></p>
<iframe src="https://video.example.com/embed/1"></iframe>
<video src="/media/clip.mp4" poster="https://old.example.com/poster.jpg"><source src="https://media.example.net/clip.webm" type="video/webm"></video>
<audio src="https://media.example.net/podcast.mp3"></audio>
<p>Unclosed tag at the end: <a href="https://broken.example.com/x"
HTML
		,
	),
	'mixed-draft'     => array(
		'post_type'    => 'post',
		'post_status'  => 'draft',
		'post_title'   => 'Fixture: mixed classic and block content',
		'post_content' => <<<'HTML'
<p>Classic intro [old_button]Go[/old_button]</p>

<!-- wp:paragraph -->
<p>Block paragraph</p>
<!-- /wp:paragraph -->

<!-- wp:code -->
<pre class="wp-block-code"><code>[wmt_button]</code></pre>
<!-- /wp:code -->
HTML
		,
	),
	'classic-private' => array(
		'post_type'    => 'page',
		'post_status'  => 'private',
		'post_title'   => 'Fixture: classic private page',
		'post_content' => '<p>Plain classic text with [legacy_notice] and <a href="https://www.example.org/">a link</a>.</p>',
	),
	'empty'           => array(
		'post_type'    => 'post',
		'post_status'  => 'publish',
		'post_title'   => 'Fixture: empty content',
		'post_content' => '',
	),
	'whitespace'      => array(
		'post_type'    => 'post',
		'post_status'  => 'publish',
		'post_title'   => 'Fixture: whitespace only',
		'post_content' => "  \n\t ",
	),
	'case-study'      => array(
		'post_type'    => 'wmt_case_study',
		'post_status'  => 'publish',
		'post_title'   => 'Fixture: custom post type',
		'post_content' => <<<'HTML'
<!-- wp:wmt-demo/notice /-->

<!-- wp:paragraph -->
<p>[wmt_note]Case study[/wmt_note] <a href="https://old.example.com/case/">old</a></p>
<!-- /wp:paragraph -->
HTML
		,
	),
	'formula-title'   => array(
		'post_type'    => 'post',
		'post_status'  => 'publish',
		'post_title'   => '=HYPERLINK("https://attacker.example.com","click")',
		'post_content' => '<p>[old_button]</p>',
	),
	'internal-type'   => array(
		'post_type'    => 'wmt_internal',
		'post_status'  => 'publish',
		'post_title'   => 'Fixture: non-public post type',
		'post_content' => '<p>[old_button]</p>',
	),
	'trashed'         => array(
		'post_type'    => 'post',
		'post_status'  => 'trash',
		'post_title'   => 'Fixture: trashed post',
		'post_content' => '<p>[old_button]</p>',
	),
);
