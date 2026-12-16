<?php
/**
 * The readme.txt FAQ has an entry for every message a store owner can meet, word for word, and lists every
 * developer filter (#66, design-guidance #15, STANDARDS §11.3).
 *
 * @package Performant\ThreeDViewer
 */

namespace Performant\ThreeDViewer\Tests;

use Performant\ThreeDViewer\Admin\ProductPanel;
use Performant\ThreeDViewer\ProductModels;
use Performant\ThreeDViewer\Uploads;
use Performant\ThreeDViewer\Viewer;
use ReflectionMethod;
use WP_UnitTestCase;

/**
 * The messages come from the code that prints them, so changing one in src/ without the readme fails here.
 */
class ReadmeTest extends WP_UnitTestCase {

	/**
	 * Temporary files made by the test.
	 *
	 * @var string[]
	 */
	private array $files = array();

	public function tear_down() {
		foreach ( $this->files as $file ) {
			if ( file_exists( $file ) ) {
				unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			}
		}
		wp_dequeue_script( Viewer::SCRIPT );
		wp_dequeue_style( Viewer::STYLE );
		parent::tear_down();
	}

	public function test_every_message_is_a_faq_question_word_for_word() {
		$questions = $this->faq_questions();
		foreach ( $this->messages() as $where => $message ) {
			$this->assertNotSame( '', $message, "Couldn't read the message from {$where}." );
			$this->assertContains( $message, $questions, "readme.txt's FAQ has no \"= {$message} =\" entry (from {$where}): add it, or update it to the new wording." );
		}
	}

	public function test_the_developer_entry_lists_every_filter_and_nothing_else() {
		$entry = $this->faq_answer( 'Which filters can developers use?' );
		$this->assertNotSame( '', $entry, 'readme.txt\'s FAQ has no "= Which filters can developers use? =" entry.' );

		preg_match_all( '/`(perf3d_[a-z0-9_]+)`/', $entry, $listed );
		$filters = $this->filters_in_src();
		$this->assertNotEmpty( $filters );
		foreach ( $filters as $filter ) {
			$this->assertContains( $filter, $listed[1], "src/ has the filter {$filter}; add it to the readme's \"Which filters can developers use?\" entry." );
		}
		foreach ( $listed[1] as $filter ) {
			$this->assertContains( $filter, $filters, "The readme lists {$filter}, which no file in src/ applies." );
		}
	}

	public function test_the_short_description_is_the_spec_one_liner() {
		preg_match( '/^## 1\. One-liner\n(.+)$/m', (string) file_get_contents( PERF3D_DIR . '/SPEC.md' ), $spec ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
		preg_match( '/^License URI: .+\n\n(.+)$/m', $this->readme(), $short );
		$this->assertNotEmpty( $spec[1] ?? '' );
		$this->assertSame( $spec[1], $short[1] ?? '', "readme.txt's short description should be SPEC §1's one-liner (#53)." );
		$this->assertLessThanOrEqual( 150, strlen( $short[1] ), 'wordpress.org cuts the short description at 150 characters.' );
	}

	public function test_the_description_says_what_it_does_and_what_it_never_does() {
		$description = $this->section( 'Description' );
		$this->assertStringNotContainsString( 'in development', $description );
		$this->assertStringContainsString( '= What it never does =', $description );
		$this->assertNotSame( '', trim( $this->section( 'Installation' ) ), 'readme.txt has no Installation section.' );
	}

	/**
	 * WPORG.md "Before submitting" 4: a Privacy note, since the plugin stores data (#85, SPEC §10).
	 */
	public function test_the_privacy_section_says_what_is_stored_and_that_nothing_leaves() {
		$privacy = $this->section( 'Privacy' );
		$this->assertNotSame( '', trim( $privacy ), 'readme.txt has no "== Privacy ==" section.' );
		foreach ( array( 'sends nothing from your site', 'GLB copy', 'nothing about your visitors or customers', 'stay in the media library' ) as $fact ) {
			$this->assertStringContainsString( $fact, $privacy );
		}
	}

	public function test_every_screenshot_has_one_caption() {
		preg_match_all( '/^(\d+)\. \S.*$/m', $this->section( 'Screenshots' ), $captions );
		$files = glob( PERF3D_DIR . '/.wordpress-org/screenshot-*.png' );
		$this->assertNotEmpty( $files );
		$this->assertSame( range( 1, count( $files ) ), array_map( 'intval', $captions[1] ), 'readme.txt needs one caption per .wordpress-org/screenshot-<n>.png, in order.' );
	}

	/**
	 * Our messages, as the code prints them, keyed by where they come from.
	 *
	 * @return array<string, string>
	 */
	private function messages(): array {
		return array(
			'Viewer::render()'                 => $this->viewer_error(),
			'Uploads::refuse_split_gltf()'     => $this->gltf_error(),
			'Admin\ProductPanel::limit_text()' => $this->limit_text(),
		);
	}

	private function viewer_error(): string {
		$model = self::factory()->attachment->create_object(
			array(
				'file'           => 'chair.glb',
				'post_mime_type' => 'model/gltf-binary',
			)
		);
		preg_match( '#<p class="perf3d-viewer__error" hidden>(.*?)</p>#', Viewer::render( $model ), $match );
		return html_entity_decode( $match[1] ?? '', ENT_QUOTES );
	}

	private function gltf_error(): string {
		$user = self::factory()->user->create_and_get( array( 'role' => 'administrator' ) );
		$user->add_cap( Uploads::capability() );
		wp_set_current_user( $user->ID );

		$path = (string) wp_tempnam( 'model.gltf' );
		file_put_contents( $path, '{"asset":{"version":"2.0"},"buffers":[{"uri":"model.bin","byteLength":4}]}' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$this->files[] = $path;

		$result = Uploads::refuse_split_gltf(
			array(
				'name'     => 'model.gltf',
				'tmp_name' => $path,
				'error'    => 0,
			)
		);
		return (string) ( $result['error'] ?? '' );
	}

	/**
	 * The limit text with the default limit, as a store owner sees it.
	 */
	private function limit_text(): string {
		$method = new ReflectionMethod( ProductPanel::class, 'limit_text' );
		$method->setAccessible( true ); // Needed before PHP 8.1.
		return (string) $method->invoke( null, ProductModels::MAX_MODELS );
	}

	/**
	 * The FAQ's questions, the text between "= " and " =".
	 *
	 * @return string[]
	 */
	private function faq_questions(): array {
		preg_match_all( '/^= (.+) =$/m', $this->faq(), $matches );
		return $matches[1];
	}

	/**
	 * The text under one FAQ question, up to the next.
	 *
	 * @param string $question The question.
	 */
	private function faq_answer( string $question ): string {
		$pattern = '/^= ' . preg_quote( $question, '/' ) . ' =$(.*?)(?=^=|\z)/ms';
		return preg_match( $pattern, $this->faq(), $match ) ? $match[1] : '';
	}

	/**
	 * The "Frequently Asked Questions" section of readme.txt.
	 */
	private function faq(): string {
		return $this->section( 'Frequently Asked Questions' );
	}

	/**
	 * One "== … ==" section of readme.txt, up to the next.
	 *
	 * @param string $name The section's name.
	 */
	private function section( string $name ): string {
		$pattern = '/^== ' . preg_quote( $name, '/' ) . ' ==$(.*?)(?=^== |\z)/ms';
		return preg_match( $pattern, $this->readme(), $match ) ? $match[1] : '';
	}

	private function readme(): string {
		return (string) file_get_contents( PERF3D_DIR . '/readme.txt' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
	}

	/**
	 * Every perf3d_ filter src/ applies.
	 *
	 * @return string[]
	 */
	private function filters_in_src(): array {
		$filters = array();
		$files   = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( PERF3D_DIR . '/src/', \RecursiveDirectoryIterator::SKIP_DOTS ) );
		foreach ( $files as $file ) {
			if ( 'php' === $file->getExtension() ) {
				preg_match_all( "/apply_filters\(\s*'(perf3d_[a-z0-9_]+)'/", (string) file_get_contents( $file->getPathname() ), $found ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
				$filters = array_merge( $filters, $found[1] );
			}
		}
		return array_values( array_unique( $filters ) );
	}
}
