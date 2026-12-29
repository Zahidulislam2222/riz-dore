<?php
/**
 * Layout of an account email. Variables come from Mail\Notice.
 *
 * @package RizDore
 * @var array{title: string, text: string, button: string, link: string} $data
 */

declare( strict_types=1 );

use RizDore\Ordering\Config\Config;
use RizDore\Ordering\Language\Language;
use RizDore\Ordering\Language\Text;

defined( 'ABSPATH' ) || exit;
?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( str_replace( '_', '-', Language::LOCALES[ Language::current() ] ) ); ?>">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title><?php echo esc_html( $data['title'] ); ?></title></head>
<body style="margin:0;background:#fbf4e4;color:#2b1a10;font-family:Arial,Helvetica,sans-serif;font-size:16px;line-height:1.5">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:24px 12px">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:16px"><tr><td style="padding:28px 24px">
	<p style="margin:0 0 8px;font-weight:bold;color:#8a4b00"><?php echo esc_html( Config::text( 'name' ) ); ?></p>
	<h1 style="margin:0 0 12px;font-size:24px;line-height:1.25"><?php echo esc_html( $data['title'] ); ?></h1>
	<p style="margin:0 0 20px"><?php echo esc_html( $data['text'] ); ?></p>
	<p style="margin:0 0 20px"><a href="<?php echo esc_url( $data['link'] ); ?>" style="display:inline-block;padding:12px 20px;border-radius:12px;background:#0a6238;color:#ffffff;font-weight:bold;text-decoration:none"><?php echo esc_html( $data['button'] ); ?></a></p>
	<p style="margin:0;font-size:14px;color:#5c4636"><?php echo esc_html( Text::get( 'email.question', array( 'phone' => Config::text( 'phone.display' ) ) ) ); ?></p>
</td></tr></table></td></tr></table></body></html>
