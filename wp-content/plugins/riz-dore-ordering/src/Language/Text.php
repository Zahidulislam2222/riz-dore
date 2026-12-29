<?php
/**
 * Words of the site, French and English side by side.
 *
 * @package RizDore
 */

declare( strict_types=1 );

namespace RizDore\Ordering\Language;

use RizDore\Ordering\Config\Clock;
use RizDore\Ordering\Config\Config;

/** Gives texts, prices and times in the present language. */
final class Text {

	public const OPTION = 'rd_texts';

	/**
	 * Words of the public site and of the panel.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function words(): array {
		static $all = null;
		$all      ??= Config::file( 'content/ui.json' ) + Config::file( 'content/panel.json' );
		return $all;
	}

	/** Does this text exist? */
	public static function has( string $key ): bool {
		return isset( self::words()[ $key ] );
	}

	/**
	 * One text. The owner's saved wording wins over the file.
	 *
	 * @param string                    $key  Text key.
	 * @param array<string, string|int> $with Values for {names}.
	 * @throws \RuntimeException When the key is unknown.
	 */
	public static function get( string $key, array $with = array() ): string {
		$language = Language::current();
		$words    = self::words();
		if ( ! isset( $words[ $key ][ $language ] ) ) {
			throw new \RuntimeException( esc_html( "Missing text: {$key} ({$language})" ) );
		}
		$saved = get_option( self::OPTION, array() );
		$text  = (string) ( $saved[ $key ][ $language ] ?? '' );
		$text  = '' === $text ? (string) $words[ $key ][ $language ] : $text;
		foreach ( $with as $name => $value ) {
			$text = str_replace( '{' . $name . '}', (string) $value, $text );
		}
		return $text;
	}

	/**
	 * Words of the file with the owner's changes, for the form.
	 *
	 * @return array<string, string>
	 */
	public static function pair( string $key ): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::words()[ $key ], array_filter( is_array( $saved ) && is_array( $saved[ $key ] ?? null ) ? $saved[ $key ] : array() ) );
	}

	/**
	 * Save the owner's wording. An empty text goes back to the original.
	 *
	 * @param array<string, array<string, string>> $texts Text key => texts by language.
	 */
	public static function save( array $texts ): void {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		foreach ( $texts as $key => $pair ) {
			$own = array_filter( $pair, static fn( string $text, string $language ): bool => '' !== $text && self::words()[ $key ][ $language ] !== $text, ARRAY_FILTER_USE_BOTH );
			unset( $saved[ $key ] );
			if ( array() !== $own ) {
				$saved[ $key ] = $own;
			}
		}
		update_option( self::OPTION, $saved );
	}

	/**
	 * Pick from a pair such as {"fr": "...", "en": "..."}.
	 *
	 * @param array<string, mixed> $pair Texts by language.
	 */
	public static function pick( array $pair ): string {
		return (string) ( $pair[ Language::current() ] ?? $pair[ Language::FRENCH ] ?? '' );
	}

	/**
	 * All texts whose key starts with a prefix, for the browser.
	 *
	 * @return array<string, string>
	 */
	public static function group( string ...$prefixes ): array {
		$result = array();
		foreach ( array_keys( Config::file( 'content/ui.json' ) ) as $key ) {
			foreach ( $prefixes as $prefix ) {
				if ( str_starts_with( (string) $key, $prefix . '.' ) ) {
					$result[ (string) $key ] = self::get( (string) $key );
				}
			}
		}
		return $result;
	}

	/** Price text: 23,99 $ or $23.99. */
	public static function money( int $cents ): string {
		$sign = $cents < 0 ? '-' : '';
		return Language::ENGLISH === Language::current()
			? $sign . '$' . number_format( abs( $cents ) / 100, 2, '.', ',' )
			: $sign . number_format( abs( $cents ) / 100, 2, ',', "\u{00A0}" ) . "\u{00A0}$";
	}

	/** Day and time text in the restaurant's time zone. */
	public static function moment( \DateTimeImmutable $at, bool $with_day = true ): string {
		return $with_day ? self::day( $at ) . ', ' . self::hour( $at ) : self::hour( $at );
	}

	/** Day and time for the middle of a sentence: "demain, 18 h 30". English day names keep their capital. */
	public static function moment_inside( \DateTimeImmutable $at ): string {
		$text = self::moment( $at );
		$days = array( self::get( 'time.today' ), self::get( 'time.tomorrow' ) );
		return Language::FRENCH === Language::current() || in_array( self::day( $at ), $days, true ) ? mb_strtolower( mb_substr( $text, 0, 1 ) ) . mb_substr( $text, 1 ) : $text;
	}

	/** Time of day: 18 h 30 or 6:30 p.m. */
	public static function hour( \DateTimeImmutable $at ): string {
		$local = $at->setTimezone( Clock::zone() );
		if ( Language::ENGLISH === Language::current() ) {
			return $local->format( 'g:i' ) . ( 'am' === $local->format( 'a' ) ? ' a.m.' : ' p.m.' );
		}
		return $local->format( 'G' ) . "\u{00A0}h" . ( '00' === $local->format( 'i' ) ? '' : "\u{00A0}" . $local->format( 'i' ) );
	}

	/** A calendar day with its year, from "2027-06-24". */
	public static function date( string $day ): string {
		$language = Language::current();
		$format   = new \IntlDateFormatter( Language::LOCALES[ $language ], \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, 'UTC', null, Language::ENGLISH === $language ? 'EEEE, MMMM d, y' : 'EEEE d MMMM y' );
		$text     = (string) $format->format( new \DateTimeImmutable( $day, new \DateTimeZone( 'UTC' ) ) );
		return Language::FRENCH === $language ? (string) preg_replace( '/\s1\s/u', ' 1er ', $text ) : $text;
	}

	/** Day name with today and tomorrow. */
	public static function day( \DateTimeImmutable $at ): string {
		$zone  = Clock::zone();
		$date  = $at->setTimezone( $zone )->format( 'Y-m-d' );
		$today = Clock::now()->setTimezone( $zone );
		if ( $today->format( 'Y-m-d' ) === $date ) {
			return self::get( 'time.today' );
		}
		if ( $today->modify( '+1 day' )->format( 'Y-m-d' ) === $date ) {
			return self::get( 'time.tomorrow' );
		}
		$language = Language::current();
		$format   = new \IntlDateFormatter(
			Language::LOCALES[ $language ],
			\IntlDateFormatter::NONE,
			\IntlDateFormatter::NONE,
			$zone,
			null,
			Language::ENGLISH === $language ? 'EEEE, MMMM d' : 'EEEE d MMMM'
		);
		$text     = (string) $format->format( $at );
		return Language::FRENCH === $language ? (string) preg_replace( '/\s1\s/u', ' 1er ', $text ) : $text;
	}
}
