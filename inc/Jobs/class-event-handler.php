<?php
/**
 * Event Handler Class
 *
 * @package ChoctawNation
 * @subpackage Events
 */

namespace ChoctawNation\Events\Jobs;

use DateTime;
use DateMalformedStringException;
use DateTimeZone;

/**
 * Event Handler
 */
class Event_Handler {
	/**
	 * The timezone to use for date comparisons
	 *
	 * @var DateTimeZone $timezone
	 */
	private DateTimeZone $timezone;

	/**
	 * The custom post type slug for events
	 *
	 * @var string $cpt_slug
	 */
	private string $cpt_slug;

	/**
	 * Today's date for comparison
	 *
	 * @var DateTime $today
	 */
	private DateTime $today;

	/**
	 * Whether the current event is being drafted due to malformed date/time fields.
	 *
	 * @var bool $is_malformed_event_datetime
	 */
	private bool $is_malformed_event_datetime = false;
	/**
	 * Constructor
	 *
	 * @param string $slug The custom post type slug for events
	 */
	public function __construct( string $slug ) {
		$this->cpt_slug = $slug;
		$this->timezone = wp_timezone();
		$this->today    = new DateTime( 'now', $this->timezone );
	}

	/**
	 * Compares today to the ACF date/time fields and updates the post status to "draft" if the event is expired
	 */
	public function expire_choctaw_events() {
		$events = get_posts(
			array(
				'post_type'      => array( $this->cpt_slug ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'post_status'    => 'publish',
			)
		);

		foreach ( $events as $event_id ) {
			if ( $this->get_is_event_expired( $event_id ) ) {
				$postdata = array(
					'ID'          => $event_id,
					'post_status' => 'draft',
				);
				wp_update_post( $postdata );
				if ( $this->is_malformed_event_datetime ) {
					$this->send_event_drafted_email( $event_id );
				}
			}
		}
	}


	/**
	 * Get the event expiry date
	 *
	 * @param int $event_id the event ID
	 * @return bool
	 */
	private function get_is_event_expired( int $event_id ): bool {
		$this->is_malformed_event_datetime = false;
		$is_all_day                        = get_field( 'event_details_time_and_date_is_all_day', $event_id );
		$start_date                        = get_field( 'event_details_time_and_date_start_date', $event_id );
		$start_time                        = get_field( 'event_details_time_and_date_start_time', $event_id );
		$end_date                          = get_field( 'event_details_time_and_date_end_date', $event_id );
		$end_time                          = get_field( 'event_details_time_and_date_end_time', $event_id );
		if ( $is_all_day ) {
			$default_end_time = ' 23:59:59';
			$end_date         = $end_date ?: $start_date; // phpcs:ignore Universal.Operators.DisallowShortTernary.Found
			if ( empty( $end_date ) ) {
				$this->is_malformed_event_datetime = true;
				return true;
			}
			$end = $this->create_datetime( $end_date . $default_end_time );
			if ( ! $end ) {
				$this->is_malformed_event_datetime = true;
				return true;
			}
			return $this->today > $end;
		}
		if ( empty( $end_date ) ) {
			$end_date = $start_date;
		}
		if ( empty( $end_time ) ) {
			$expiry = $this->create_datetime( "{$end_date} {$start_time}" );
			if ( ! $expiry ) {
				$this->is_malformed_event_datetime = true;
				return true;
			}
			$expiry->modify( '+1 hour' );
		} else {
			$expiry = $this->create_datetime( "{$end_date} {$end_time}" );
			if ( ! $expiry ) {
				$this->is_malformed_event_datetime = true;
				return true;
			}
		}
		return $this->today > $expiry;
	}

	/**
	 * Safely create a DateTime object in the configured timezone.
	 *
	 * @param string $datetime_string date/time string
	 * @return DateTime|null
	 */
	private function create_datetime( string $datetime_string ): ?DateTime {
		if ( '' === trim( $datetime_string ) ) {
			return null;
		}

		try {
			return new DateTime( $datetime_string, $this->timezone );
		} catch ( DateMalformedStringException $exception ) {
			return null;
		}
	}

	/**
	 * Send notification when an event is drafted by expiry.
	 *
	 * @param int $event_id the event ID
	 * @return void
	 */
	private function send_event_drafted_email( int $event_id ): void {
		$title     = get_the_title( $event_id );
		$edit_link = get_edit_post_link( $event_id, '' );
		if ( ! $edit_link ) {
			$edit_link = admin_url( sprintf( 'post.php?post=%d&action=edit', $event_id ) );
		}
		$body      = sprintf(
			'Event %1$s was drafted on choctaw landing. if this was done in error, edit it here %2$s',
			$title,
			$edit_link
		);

		wp_mail( 'digital@choctawnation.com', 'Choctaw Landing event drafted', $body );
	}
}
