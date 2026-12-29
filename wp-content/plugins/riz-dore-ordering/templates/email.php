<?php
/**
 * Email layout. Variables come from Mail\Message.
 *
 * @package RizDore
 * @var array<string, mixed> $data
 */

declare( strict_types=1 );

use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Language\Text;

defined( 'ABSPATH' ) || exit;
?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( str_replace( '_', '-', $data['language'] ) ); ?>">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title><?php echo esc_html( $data['title'] ); ?></title></head>
<body style="margin:0;background:#fbf4e4;color:#2b1a10;font-family:Arial,Helvetica,sans-serif;font-size:16px;line-height:1.5">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:24px 12px">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:16px">
<tr><td style="padding:28px 24px 8px">
	<p style="margin:0 0 8px;font-weight:bold;color:#8a4b00"><?php echo esc_html( Config::text( 'name' ) ); ?></p>
	<h1 style="margin:0 0 12px;font-size:24px;line-height:1.25"><?php echo esc_html( $data['title'] ); ?></h1>
	<p style="margin:0 0 16px"><?php echo esc_html( $data['intro'] ); ?></p>
	<p style="margin:0 0 4px"><strong><?php echo esc_html( $data['mode'] ); ?></strong><br><?php echo esc_html( $data['when'] ); ?><br><?php echo esc_html( $data['address'] ); ?></p>
	<p style="margin:0 0 16px"><?php echo esc_html( $data['payment'] ); ?></p>
	<?php if ( '' !== $data['reason'] ) : ?>
		<p style="margin:0 0 16px"><?php echo esc_html( $data['reason'] ); ?></p>
	<?php endif; ?>
	<?php if ( '' !== $data['track'] ) : ?>
		<p style="margin:0 0 20px"><a href="<?php echo esc_url( $data['track'] ); ?>" style="display:inline-block;padding:12px 20px;border-radius:12px;background:#0a6238;color:#ffffff;font-weight:bold;text-decoration:none"><?php echo esc_html( Text::get( 'track.button' ) ); ?></a></p>
	<?php endif; ?>
	<?php if ( '' !== $data['call'] ) : ?>
		<p style="margin:0 0 16px"><strong><?php echo esc_html( $data['call'] ); ?></strong></p>
	<?php endif; ?>
	<?php if ( '' !== $data['note'] ) : ?>
		<p style="margin:0 0 16px"><strong><?php echo esc_html( Text::get( 'email.note' ) ); ?></strong><br><?php echo esc_html( $data['note'] ); ?></p>
	<?php endif; ?>
</td></tr>
<tr><td style="padding:0 24px 8px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0">
	<?php foreach ( $data['lines'] as $line ) : ?>
	<tr><td style="padding:10px 0;border-top:1px solid #eadfc8"><strong><?php echo esc_html( $line['name'] ); ?></strong>
		<?php foreach ( $line['details'] as $detail ) : ?>
			<br><span style="font-size:14px;color:#5c4636"><?php echo esc_html( $detail ); ?></span>
		<?php endforeach; ?>
	</td><td align="right" valign="top" style="padding:10px 0;border-top:1px solid #eadfc8;white-space:nowrap"><?php echo esc_html( $line['price'] ); ?></td></tr>
	<?php endforeach; ?>
	<?php foreach ( $data['totals'] as $total ) : ?>
	<tr><td style="padding:6px 0;<?php echo $total['strong'] ? 'font-weight:bold;font-size:18px' : ''; ?>"><?php echo esc_html( $total['label'] ); ?></td>
		<td align="right" style="padding:6px 0;<?php echo $total['strong'] ? 'font-weight:bold;font-size:18px' : ''; ?>"><?php echo esc_html( $total['value'] ); ?></td></tr>
	<?php endforeach; ?>
</table></td></tr>
<tr><td style="padding:16px 24px 28px;font-size:14px;color:#5c4636">
	<p style="margin:0 0 8px"><?php echo esc_html( Text::get( 'email.question', array( 'phone' => $data['phone'] ) ) ); ?></p>
	<p style="margin:0"><?php echo esc_html( Text::get( 'site.honest' ) ); ?></p>
</td></tr></table></td></tr></table></body></html>
