<?php
/**
 * Tests Event_Handler expiry behavior.
 *
 * @package ChoctawNation
 */

namespace ChoctawNation\Tests;

use ChoctawNation\Events\Jobs\Event_Handler;
use DateTimeImmutable;
use WP_UnitTestCase;

/**
 * Test Event Handler
 */
class Test_Event_Handler extends WP_UnitTestCase {

	/**
	 * The custom post type slug for events
	 *
	 * @var string $cpt
	 */
	private string $cpt = 'event';

	/**
	 * The Event_Handler instance being tested
	 *
	 * @var Event_Handler $handler
	 */
	private Event_Handler $handler;

	/**
	 * Captured wp_mail arguments from pre_wp_mail filter.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $captured_emails = array();

	/**
	 * Set up the test environment
	 */
	public function set_up() {
		parent::set_up();
		$this->handler         = new Event_Handler( $this->cpt );
		$this->captured_emails = array();
		add_filter( 'pre_wp_mail', array( $this, 'capture_wp_mail' ), 10, 2 );
	}

	/**
	 * Tear down the test environment.
	 */
	public function tear_down() {
		remove_filter( 'pre_wp_mail', array( $this, 'capture_wp_mail' ), 10 );
		parent::tear_down();
	}

	/**
	 * Helper method to set ACF fields for testing
	 *
	 * @param int    $post_id the post ID
	 * @param string $key the field key
	 * @param mixed  $value the value to set
	 */
	private function set_field( int $post_id, string $key, $value ) {
		if ( function_exists( 'update_field' ) ) {
			update_field( $key, $value, $post_id );
		} else {
			update_post_meta( $post_id, $key, $value );
		}
	}

	/**
	 * Capture wp_mail calls in tests and short-circuit sending.
	 *
	 * @param null|bool $pre short-circuit return value
	 * @param array     $atts wp_mail arguments
	 * @return bool
	 */
	public function capture_wp_mail( $pre, array $atts ): bool {
		$this->captured_emails[] = $atts;
		return true;
	}

	/**
	 * Parameterized test for various event expiry scenarios.
	 *
	 * @dataProvider data_events
	 *
	 * @param array  $fields          Associative ACF/meta fields to set on the post.
	 * @param string $expected_status Expected post_status after expiry run.
	 */
	public function test_expiry_behavior( array $fields, string $expected_status ) {
		$post_id = self::factory()->post->create(
			array(
				'post_type'   => $this->cpt,
				'post_status' => 'publish',
			)
		);

		foreach ( $fields as $key => $value ) {
			$this->set_field( $post_id, $key, $value );
		}

		$this->handler->expire_choctaw_events();

		$this->assertSame( $expected_status, get_post( $post_id )->post_status );
	}

	/**
	 * Ensures an already created past event is set to draft when expiry runs.
	 */
	public function test_created_event_expires_on_method_call() {
		$now     = new DateTimeImmutable( 'now', wp_timezone() );
		$post_id = self::factory()->post->create(
			array(
				'post_type'   => $this->cpt,
				'post_status' => 'publish',
			)
		);

		$this->set_field( $post_id, 'event_details_time_and_date_is_all_day', true );
		$this->set_field( $post_id, 'event_details_time_and_date_start_date', $now->modify( '-2 day' )->format( 'Y-m-d' ) );
		$this->set_field( $post_id, 'event_details_time_and_date_end_date', $now->modify( '-1 day' )->format( 'Y-m-d' ) );

		$this->assertSame( 'publish', get_post( $post_id )->post_status );

		$this->handler->expire_choctaw_events();

		$this->assertSame( 'draft', get_post( $post_id )->post_status );
		$this->assertCount( 0, $this->captured_emails );
	}

	/**
	 * Ensures malformed or empty datetime fields do not throw and still draft the event.
	 */
	public function test_empty_datetime_fields_draft_and_send_email() {
		$post_id = self::factory()->post->create(
			array(
				'post_type'   => $this->cpt,
				'post_status' => 'publish',
				'post_title'  => 'Malformed Event',
			)
		);

		$this->set_field( $post_id, 'event_details_time_and_date_is_all_day', false );
		$this->set_field( $post_id, 'event_details_time_and_date_start_date', '' );
		$this->set_field( $post_id, 'event_details_time_and_date_start_time', '' );
		$this->set_field( $post_id, 'event_details_time_and_date_end_date', '' );
		$this->set_field( $post_id, 'event_details_time_and_date_end_time', '' );

		$this->handler->expire_choctaw_events();

		$this->assertSame( 'draft', get_post( $post_id )->post_status );
		$this->assertCount( 1, $this->captured_emails );
		$this->assertSame( 'digital@choctawnation.com', $this->captured_emails[0]['to'] );
		$this->assertSame( 'Choctaw Landing event drafted', $this->captured_emails[0]['subject'] );
		$this->assertStringContainsString( 'Event Malformed Event was drafted on choctaw landing.', $this->captured_emails[0]['message'] );
		$this->assertStringContainsString( admin_url( sprintf( 'post.php?post=%d&action=edit', $post_id ) ), $this->captured_emails[0]['message'] );
	}

	/**
	 * Data provider with different event field combinations and expected outcomes.
	 *
	 * @return array[]
	 */
	public function data_events(): array {
		$now               = new DateTimeImmutable( 'now', wp_timezone() );
		$past_start_date   = $now->modify( '-2 day' )->format( 'Y-m-d' );
		$past_end_date     = $now->modify( '-1 day' )->format( 'Y-m-d' );
		$future_start_date = $now->modify( '+1 day' )->format( 'Y-m-d' );
		$future_end_date   = $now->modify( '+2 day' )->format( 'Y-m-d' );
		return array(
			'past all day event should expire'          => array(
				array(
					'event_details_time_and_date_is_all_day' => true,
					'event_details_time_and_date_start_date' => $past_start_date,
					'event_details_time_and_date_end_date' => $past_end_date,
				),
				'draft',
			),
			'future all day event should be published'  => array(
				array(
					'event_details_time_and_date_is_all_day' => true,
					'event_details_time_and_date_start_date' => $future_start_date,
					'event_details_time_and_date_end_date' => $future_end_date,
				),
				'publish',
			),
			'current all day event w/o time should be published' => array(
				array(
					'event_details_time_and_date_is_all_day' => true,
					'event_details_time_and_date_start_date' => $now->format( 'Y-m-d' ),
					'event_details_time_and_date_end_date' => '',
				),
				'publish',
			),
			'future event should be published'          => array(
				array(
					'event_details_time_and_date_is_all_day' => false,
					'event_details_time_and_date_start_date' => $future_start_date,
					'event_details_time_and_date_end_date' => $future_end_date,
				),
				'publish',
			),
			'past event without end date should expire' => array(
				array(
					'event_details_time_and_date_is_all_day' => false,
					'event_details_time_and_date_start_date' => $past_start_date,
					'event_details_time_and_date_end_date' => '',
					'event_details_time_and_date_end_time' => '',
				),
				'draft',
			),
			'past event with time < now should expire'  => array(
				array(
					'event_details_time_and_date_is_all_day' => false,
					'event_details_time_and_date_start_date' => $past_start_date,
					'event_details_time_and_date_end_date' => $now->format( 'Y-m-d' ),
					'event_details_time_and_date_end_time' => '00:00',
				),
				'draft',
			),
			'past event with time == now should expire' => array(
				array(
					'event_details_time_and_date_is_all_day' => false,
					'event_details_time_and_date_start_date' => $past_start_date,
					'event_details_time_and_date_end_date' => $now->format( 'Y-m-d' ),
					'event_details_time_and_date_end_time' => $now->format( 'H:i' ),
				),
				'draft',
			),
			'current event with no end time should expire if now < start time +1 hr' => array(
				array(
					'event_details_time_and_date_is_all_day' => false,
					'event_details_time_and_date_start_date' => $now->modify( '-2 hour' )->format( 'Y-m-d' ),
					'event_details_time_and_date_end_date' => $now->format( 'Y-m-d' ),
					'event_details_time_and_date_end_time' => '',
				),
				'draft',
			),
			'ongoing event that ends in the future should be published' => array(
				array(
					'event_details_time_and_date_is_all_day' => false,
					'event_details_time_and_date_start_date' => $past_start_date,
					'event_details_time_and_date_start_time' => $now->format( 'H:i' ),
					'event_details_time_and_date_end_date' => $future_end_date,
				),
				'publish',
			),
		);
	}
}
