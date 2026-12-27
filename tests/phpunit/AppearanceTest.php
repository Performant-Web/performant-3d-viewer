<?php
/**
 * Appearance: cleaning a model's look settings (F8).
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer\Tests;

use Performant\ThreeDViewer\Appearance;
use WP_UnitTestCase;

/**
 * Covers src/Appearance.php.
 */
class AppearanceTest extends WP_UnitTestCase {

	public function test_colours() {
		$this->assertSame( array( 'bg' => '#fff' ), Appearance::clean( array( 'bg' => '#FFF' ) )['values'] );
		$this->assertSame( array( 'bg' => '#12ab34' ), Appearance::clean( array( 'bg' => '#12ab34' ) )['values'] );
		$this->assertSame( array(), Appearance::clean( array( 'bg' => 'transparent' ) )['values'] );
		$this->assertSame( array(), Appearance::clean( array( 'bg' => 'transparent' ) )['invalid'] );
		foreach ( array( 'red', '#12345', 'rgb(0,0,0)' ) as $bad ) {
			$result = Appearance::clean( array( 'bg' => $bad ) );
			$this->assertSame( array(), $result['values'], $bad );
			$this->assertSame( array( 'bg' ), $result['invalid'], $bad );
		}
	}

	public function test_exposure() {
		$this->assertSame( array( 'exposure' => 0.2 ), Appearance::clean( array( 'exposure' => 0.2 ) )['values'] );
		$this->assertSame( array( 'exposure' => 3.0 ), Appearance::clean( array( 'exposure' => 3 ) )['values'] );
		$this->assertSame( array( 'exposure' => 1.5 ), Appearance::clean( array( 'exposure' => '1.5' ) )['values'] );
		$this->assertSame( array(), Appearance::clean( array( 'exposure' => 1 ) )['values'] );
		foreach ( array( 9, 0.1, 'abc' ) as $bad ) {
			$result = Appearance::clean( array( 'exposure' => $bad ) );
			$this->assertSame( array(), $result['values'] );
			$this->assertSame( array( 'exposure' ), $result['invalid'] );
		}
	}

	public function test_shadow() {
		$this->assertSame( array(), Appearance::clean( array( 'shadow' => 0 ) )['values'] );
		$this->assertSame( array(), Appearance::clean( array( 'shadow' => 0 ) )['invalid'] );
		$this->assertSame( array( 'shadow' => 2.0 ), Appearance::clean( array( 'shadow' => 2 ) )['values'] );
		$this->assertSame( array( 'shadow' ), Appearance::clean( array( 'shadow' => -1 ) )['invalid'] );
	}

	public function test_a_missing_key_is_neither_stored_nor_invalid() {
		$this->assertSame(
			array(
				'values'  => array(),
				'invalid' => array(),
			),
			Appearance::clean( array() )
		);
	}

	public function test_attributes_and_style() {
		$this->assertSame(
			array(
				'exposure'         => '1.5',
				'shadow-intensity' => '1',
			),
			Appearance::attributes(
				array(
					'exposure' => 1.5,
					'shadow'   => 1.0,
				)
			)
		);
		$this->assertSame( array(), Appearance::attributes( array() ) );
		$this->assertSame( 'background-color:#ffffff', Appearance::style( array( 'bg' => '#fff' ) ) );
		$this->assertSame( '', Appearance::style( array() ) );
	}

	public function test_merge_override_wins_per_key() {
		$stored = array(
			'bg'       => '#000000',
			'exposure' => 2.0,
		);
		$this->assertSame(
			array(
				'bg'       => '#fff',
				'exposure' => 2.0,
				'shadow'   => 0.5,
			),
			Appearance::merge(
				$stored,
				array(
					'bg'     => '#FFF',
					'shadow' => '0.5',
				)
			)
		);
	}

	public function test_merge_ignores_an_invalid_override() {
		$stored = array(
			'bg'       => '#000000',
			'exposure' => 2.0,
		);
		$this->assertSame(
			$stored,
			Appearance::merge(
				$stored,
				array(
					'bg'       => 'red',
					'exposure' => '9',
				)
			)
		);
	}

	public function test_merge_defaults_remove_stored_values() {
		$stored = array(
			'bg'       => '#000000',
			'exposure' => 2.0,
			'shadow'   => 1.0,
		);
		$this->assertSame(
			array(),
			Appearance::merge(
				$stored,
				array(
					'bg'       => 'transparent',
					'exposure' => '1',
					'shadow'   => '0',
				)
			)
		);
	}

	public function test_merge_with_an_empty_override_returns_the_stored_values() {
		$stored = array( 'bg' => '#000000' );
		$this->assertSame( $stored, Appearance::merge( $stored, array() ) );
		$this->assertSame( $stored, Appearance::merge( $stored, array( 'bg' => '' ) ) );
	}
}
