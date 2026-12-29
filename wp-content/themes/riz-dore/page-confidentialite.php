<?php
/**
 * Personal data page.
 *
 * @package RizDore
 */

use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Config\Environment;
use RizDore\Ordering\Language\Language;
use RizDore\Ordering\Privacy\Privacy;

get_header();
$rd_page = get_queried_object();
$rd_html = Language::ENGLISH === Language::current() ? (string) get_post_meta( $rd_page->ID, '_rd_content_en', true ) : $rd_page->post_content;
$rd_html = strtr(
	$rd_html,
	array(
		'{days}'           => (string) Privacy::days(),
		'{backup_days}'    => (string) Environment::int( 'BACKUP_KEEP_DAYS' ),
		'{log_days}'       => (string) Config::int( 'privacy.log_days' ),
		'{activity_days}'  => (string) Config::int( 'privacy.activity_days' ),
		'{account_months}' => (string) Config::int( 'privacy.account_months' ),
		'{contact}'        => Config::text( 'privacy_contact.name' ),
		'{email}'          => Config::text( 'privacy_contact.email' ),
	)
);
?>
<article class="wrap prose">
	<h1><?php the_title(); ?></h1>
	<?php echo wp_kses_post( $rd_html ); ?>
</article>
<?php
get_footer();
