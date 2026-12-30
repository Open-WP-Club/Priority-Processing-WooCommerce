<?php
/**
 * Dispatch schedule
 *
 * Working days and holidays decide when a priority order actually ships: an
 * order placed after the same-day cutoff, on a weekend or on a holiday ships
 * on the next working day.
 *
 * @package WooCommerce_Priority_Processing
 * @since 1.10.0
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Core_Schedule {

	/** ISO-8601 weekday numbers (1 = Monday … 7 = Sunday). */
	public const ALL_DAYS = array( '1', '2', '3', '4', '5', '6', '7' );

	/** Order meta: the date (Y-m-d, store timezone) a priority order should ship by. */
	public const DISPATCH_META = '_wpp_dispatch_by';

	/**
	 * Working weekdays as ISO numbers. Every day when nothing valid is saved.
	 *
	 * @return int[]
	 */
	public static function get_working_days(): array {
		$days = get_option( 'wpp_working_days', self::ALL_DAYS );
		$days = is_array( $days ) ? array_values(
			array_unique(
				array_filter(
					array_map( 'intval', $days ),
					static fn( int $day ): bool => $day >= 1 && $day <= 7
				)
			)
		) : array();

		return $days ?: array_map( 'intval', self::ALL_DAYS );
	}

	/**
	 * Holidays: 'Y-m-d' for a single date, 'm-d' for a date every year.
	 *
	 * @return string[]
	 */
	public static function get_holidays(): array {
		return self::parse_holidays( (string) get_option( 'wpp_holidays', '' ) );
	}

	/**
	 * Valid holiday entries from the settings text (one per line).
	 *
	 * @return string[]
	 */
	public static function parse_holidays( string $text ): array {
		$holidays = array();
		foreach ( preg_split( '/[\r\n,]+/', $text ) ?: array() as $line ) {
			$line = trim( $line );
			if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $line, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
				$holidays[] = $line;
			} elseif ( preg_match( '/^(\d{2})-(\d{2})$/', $line, $m ) && checkdate( (int) $m[1], (int) $m[2], 2000 ) ) {
				$holidays[] = $line;
			}
		}

		return array_values( array_unique( $holidays ) );
	}

	/**
	 * Whether orders are dispatched on this day.
	 */
	public static function is_working_day( DateTimeImmutable $day ): bool {
		if ( ! in_array( (int) $day->format( 'N' ), self::get_working_days(), true ) ) {
			return false;
		}

		$holidays = self::get_holidays();

		return ! in_array( $day->format( 'Y-m-d' ), $holidays, true ) && ! in_array( $day->format( 'm-d' ), $holidays, true );
	}

	/**
	 * First working day after the given day (midnight, same timezone).
	 */
	public static function next_working_day( DateTimeImmutable $day ): DateTimeImmutable {
		$day = $day->setTime( 0, 0 );
		// A year of holidays at most; past that the settings make no sense, so fall back to the next day.
		for ( $i = 1; $i <= 366; $i++ ) {
			$candidate = $day->modify( "+{$i} day" );
			if ( self::is_working_day( $candidate ) ) {
				return $candidate;
			}
		}

		return $day->modify( '+1 day' );
	}

	/**
	 * Whether the same-day cutoff time has passed (false when no cutoff is set).
	 */
	public static function is_past_cutoff( DateTimeImmutable $now ): bool {
		$cutoff_time = (string) get_option( 'wpp_cutoff_time', '' );
		if ( ! preg_match( '/^([01]\d|2[0-3]):([0-5]\d)$/', $cutoff_time, $m ) ) {
			return false;
		}

		return $now >= $now->setTime( (int) $m[1], (int) $m[2] );
	}

	/**
	 * Day a priority order placed now is dispatched (midnight, store timezone).
	 */
	public static function get_dispatch_date( ?DateTimeImmutable $now = null ): DateTimeImmutable {
		$now   = $now ?? new DateTimeImmutable( 'now', wp_timezone() );
		$today = $now->setTime( 0, 0 );

		if ( self::is_working_day( $today ) && ! self::is_past_cutoff( $now ) ) {
			return $today;
		}

		return self::next_working_day( $today );
	}

	/**
	 * "today", "tomorrow" or a localized "Monday, 29 December".
	 */
	public static function format_day( DateTimeImmutable $day, ?DateTimeImmutable $now = null ): string {
		$now  = $now ?? new DateTimeImmutable( 'now', $day->getTimezone() );
		$diff = (int) $now->setTime( 0, 0 )->diff( $day->setTime( 0, 0 ) )->format( '%r%a' );

		if ( 0 === $diff ) {
			return __( 'today', 'woo-priority' );
		}
		if ( 1 === $diff ) {
			return __( 'tomorrow', 'woo-priority' );
		}

		return function_exists( 'wp_date' )
			? (string) wp_date( 'l, j F', $day->getTimestamp(), $day->getTimezone() )
			: $day->format( 'l, j F' );
	}

	/**
	 * Customer-facing estimated dispatch line ('' when the setting is off).
	 */
	public static function get_dispatch_message( ?DateTimeImmutable $now = null ): string {
		if ( get_option( 'wpp_dispatch_date_enabled', '0' ) !== '1' ) {
			return '';
		}

		$now = $now ?? new DateTimeImmutable( 'now', wp_timezone() );

		return sprintf(
			/* translators: %s: "today", "tomorrow" or a date such as "Monday, 29 December" */
			__( 'Estimated dispatch with priority: %s', 'woo-priority' ),
			self::format_day( self::get_dispatch_date( $now ), $now )
		);
	}

	/**
	 * Localized weekday names keyed by ISO number, for the settings field.
	 *
	 * @return array<string, string>
	 */
	public static function get_weekday_options(): array {
		global $wp_locale;

		$options = array();
		foreach ( self::ALL_DAYS as $iso ) {
			// WP_Locale counts from Sunday = 0.
			$options[ $iso ] = isset( $wp_locale ) && is_object( $wp_locale )
				? $wp_locale->get_weekday( (int) $iso % 7 )
				: gmdate( 'l', strtotime( "Sunday +{$iso} days" ) );
		}

		return $options;
	}

	/**
	 * Store the dispatch date on a priority order.
	 */
	public static function stamp_order( \WC_Order $order, ?DateTimeImmutable $now = null ): void {
		$order->update_meta_data( self::DISPATCH_META, self::get_dispatch_date( $now )->format( 'Y-m-d' ) );
	}

	/**
	 * Dispatch date stored on an order, formatted for display ('' when none).
	 */
	public static function get_order_dispatch_label( \WC_Order $order ): string {
		$date = (string) $order->get_meta( self::DISPATCH_META );
		$day  = $date !== '' ? DateTimeImmutable::createFromFormat( '!Y-m-d', $date, wp_timezone() ) : false;

		return $day ? self::format_day( $day ) : '';
	}
}
