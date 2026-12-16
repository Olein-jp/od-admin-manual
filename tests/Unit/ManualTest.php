<?php
/**
 * マニュアル原稿とパッケージの単体テスト。
 *
 * @package OD_Admin_Manual
 */

use OleinDesign\AdminManual\Catalog;
use OleinDesign\AdminManual\Markdown;
use OleinDesign\AdminManual\Package;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ManualTest extends TestCase {

	public function test_front_matter_and_titles_keep_original_source(): void {
		$markdown = new Markdown();
		$source   = "---\norder: 0\ncategory_order: 4\nunknown: preserved\n---\n# 最初\n# 二番目\n";
		$result   = $markdown->describe( 'basic/login.md', $source );

		self::assertSame( '最初', $result['title'] );
		self::assertSame( 0, $result['order'] );
		self::assertSame( 4, $result['category_order'] );
		self::assertSame( 'preserved', $markdown->split( $source )[0]['unknown'] );
		self::assertSame( 'login', $markdown->describe( 'basic/login.markdown', '本文' )['title'] );
		self::assertSame( '明示', $markdown->describe( 'basic/login.md', "---\ntitle: 明示\n---\n# 最初" )['title'] );
	}

	#[DataProvider( 'invalid_orders' )]
	public function test_invalid_order_is_unspecified_and_warns( string $scalar ): void {
		$result = ( new Markdown() )->describe( 'page.md', "---\norder: $scalar\n---\n# Page" );
		self::assertNull( $result['order'] );
		self::assertSame( array( 'order' ), $result['warnings'] );
	}

	public static function invalid_orders(): array {
		return array( array( '-1' ), array( '1.1' ), array( '"5"' ), array( 'true' ), array( 'null' ) );
	}

	public function test_malformed_yaml_is_rejected(): void {
		$this->expectExceptionMessage( 'yaml' );
		( new Markdown() )->describe( 'page.md', "---\norder: [1,\n---\n# Page" );
	}

	public function test_invalid_capability_fails_closed(): void {
		$markdown = new Markdown();
		$document = $markdown->describe( 'page.md', "---\ncapability: false\n---\n# Page" );
		self::assertTrue( $document['denied'] );
		self::assertContains( 'capability', $document['warnings'] );
		self::assertFalse( $markdown->describe( 'public.md', '# Page' )['denied'] );
	}

	public function test_zero_order_category_conflicts_and_path_ties(): void {
		$document = static fn( string $path, string $category, ?int $group, ?int $order ): array => array(
			'path' => $path,
			'document' => array( 'category' => $category, 'category_order' => $group, 'order' => $order ),
		);
		$pages = array(
			'late'     => $document( 'z.md', 'a', 6, null ),
			'group-b'  => $document( 'b.md', 'b', 4, 0 ),
			'zero'     => $document( 'c.md', 'a', 2, 0 ),
			'tie'      => $document( 'a.md', 'a', 5, 0 ),
			'blank'    => $document( 'x.md', '', null, null ),
			'ungrouped' => $document( 'm.md', '0', null, 0 ),
		);
		self::assertSame( array( 'blank', 'tie', 'zero', 'late', 'group-b', 'ungrouped' ), array_keys( Catalog::ordered( $pages ) ) );
	}

	public function test_relative_references_resolve_without_escaping_package(): void {
		self::assertSame( array( 'images/画面.png', '' ), Package::reference( 'basic/login.md', '../images/%E7%94%BB%E9%9D%A2.png' ) );
		self::assertSame( array( 'basic/login.md', '目次' ), Package::reference( 'basic/login.md', '#目次' ) );
		self::assertNull( Package::reference( 'basic/login.md', '../../outside.png' ) );
		self::assertNull( Package::reference( 'basic/login.md', '//example.org/image.png' ) );
		self::assertNotSame( Package::id( 'a/login.md' ), Package::id( 'b/login.md' ) );
	}

	public function test_archive_preserves_nested_paths_and_raw_bytes(): void {
		$source = "---\r\nunknown: preserve\r\n---\r\n# Example\r\n";
		$this->with_zip(
			array( 'manual/basic/start.md' => $source, 'manual/news.markdown' => '# News', '__MACOSX/noise' => 'ignored' ),
			function ( string $file ) use ( $source ): void {
				$files = iterator_to_array( ( new Package( Package::defaults() ) )->archive( $file ) );
				self::assertSame( array( 'basic/start.md', 'news.markdown' ), array_column( $files, 'path' ) );
				self::assertSame( $source, $files[0]['payload'] );
				self::assertSame( hash( 'sha256', $source ), $files[0]['hash'] );
			}
		);
	}

	public function test_archive_requires_supported_image_content(): void {
		$this->expectExceptionMessage( 'format' );
		$this->with_zip(
			array( 'start.md' => '# Example', 'images/false.png' => 'not image bytes' ),
			static fn( string $file ) => iterator_to_array( ( new Package( Package::defaults() ) )->archive( $file ) )
		);
	}

	public function test_archive_enforces_size_limits(): void {
		$this->expectExceptionMessage( 'size' );
		$this->with_zip(
			array( 'start.md' => str_repeat( 'a', 48 ), 'other.md' => str_repeat( 'b', 48 ) ),
			static fn( string $file ) => iterator_to_array( ( new Package( array_replace( Package::defaults(), array( 'total' => 90 ) ) ) )->archive( $file ) )
		);
	}

	public function test_archive_enforces_relative_file_paths(): void {
		$this->expectExceptionMessage( 'path' );
		$this->with_zip(
			array( 'manual/../outside.md' => '# Example' ),
			static fn( string $file ) => iterator_to_array( ( new Package( Package::defaults() ) )->archive( $file ) )
		);
	}

	private function with_zip( array $files, callable $test ): void {
		$temporary = tempnam( sys_get_temp_dir(), 'od-am-' );
		self::assertIsString( $temporary );
		try {
			$archive = new ZipArchive();
			self::assertTrue( $archive->open( $temporary, ZipArchive::OVERWRITE ) );
			foreach ( $files as $path => $data ) {
				self::assertTrue( $archive->addFromString( $path, $data ) );
				self::assertTrue( $archive->setExternalAttributesName( $path, ZipArchive::OPSYS_UNIX, 0100644 << 16 ) );
			}
			self::assertTrue( $archive->close() );
			$test( $temporary );
		} finally {
			unlink( $temporary );
		}
	}
}
