<?php

namespace KemyPayWhmcs\Tests\Unit;

use KemyPayWhmcs\Tests\TestCase;

/**
 * Guards the public repository: no third-party provider names (checked by SHA-256 fingerprint, never spelled here),
 * worldwide wording, one public contact, versions in sync.
 */
final class RepositoryTest extends TestCase {

	/** First 16 hex characters of SHA-256 of words that must never be published. */
	const FORBIDDEN_FINGERPRINTS = array(
		'7f9f0fee24a32d38',
		'32c002a10b29b0e3',
		'e0cdb825437213f3',
		'6fc5dc837b912078',
		'697e7458abc07661',
		'e112c4b7454aa135',
		'95a5bde3268419e6',
		'cb4043b2b7f31179',
		'7584adda721543c1',
	);

	private function published_files() {
		$root  = dirname( __DIR__, 2 );
		$files = array();
		$it    = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root, \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $file ) {
			$path = substr( $file->getPathname(), strlen( $root ) + 1 );
			if ( preg_match( '#^(vendor|build|\.git|\.phpunit\.cache)/#', $path ) || in_array( $path, array( 'OPEN_QUESTIONS.md', 'composer.lock', '.phpunit.result.cache' ), true ) ) {
				continue;
			}
			if ( preg_match( '/\.(png|jpe?g|gif|webp|mo|zip)$/i', $path ) ) {
				continue;
			}
			$files[ $path ] = (string) file_get_contents( $file->getPathname() );
		}
		$this->assertNotEmpty( $files );
		return $files;
	}

	public function test_no_provider_name_is_published() {
		foreach ( $this->published_files() as $path => $content ) {
			preg_match_all( '/[a-z0-9]+(?:\.[a-z]+)?/', strtolower( $content ), $words );
			foreach ( array_unique( $words[0] ) as $word ) {
				$candidates = array( $word );
				if ( false !== strpos( $word, '.' ) ) {
					$candidates[] = strstr( $word, '.', true );
				}
				foreach ( $candidates as $candidate ) {
					$this->assertNotContains( substr( hash( 'sha256', $candidate ), 0, 16 ), self::FORBIDDEN_FINGERPRINTS, sprintf( 'Forbidden word in %s', $path ) );
				}
			}
		}
	}

	public function test_worldwide_wording_and_one_public_contact() {
		foreach ( $this->published_files() as $path => $content ) {
			if ( 'tests/Unit/RepositoryTest.php' === $path ) {
				continue; // The guard itself spells the words it forbids.
			}
			$this->assertDoesNotMatchRegularExpression( '/africa|african|afrique|diaspora/i', $content, $path );
			preg_match_all( '/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/', $content, $emails );
			foreach ( $emails[0] as $email ) {
				$this->assertContains( strtolower( $email ), array( 'hi@kemypay.com', 'customer@example.com' ), sprintf( '%s in %s', $email, $path ) );
			}
		}
	}

	public function test_fake_keys_never_look_like_real_ones() {
		foreach ( $this->published_files() as $path => $content ) {
			preg_match_all( '/\b(?:sk|pk)_(?:test|live)_[A-Za-z0-9_]+|\bwhsec_[A-Za-z0-9_]+/', $content, $keys );
			foreach ( $keys[0] as $key ) {
				$this->assertMatchesRegularExpression( '/^(?:(?:sk|pk)_(?:test|live)_fake_|whsec_fake_)/', $key, sprintf( '%s in %s', $key, $path ) );
			}
		}
	}

	public function test_versions_are_in_sync() {
		$root = dirname( __DIR__, 2 );
		$this->assertStringContainsString( '## ' . \KemyPayWhmcs\Version::VERSION . ' — ', file_get_contents( $root . '/CHANGELOG.md' ) );
	}
}
