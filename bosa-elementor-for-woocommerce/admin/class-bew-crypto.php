<?php
/**
 * BEW_Crypto
 *
 * Small at-rest encryption helper for single string secrets (AI provider API
 * keys).
 *
 * Format (2.1.5+): "bew2:" + base64( IV(16) . HMAC-SHA256(32) . ciphertext ),
 * AES-256-CBC with an HMAC over IV + ciphertext (encrypt-then-MAC), using
 * separate encryption and MAC keys derived from AUTH_KEY / SECURE_AUTH_KEY.
 * A changed ciphertext fails the HMAC check and decrypts to ''.
 *
 * Values saved before 2.1.5 have no prefix (base64( IV . ciphertext ), key
 * sha256( AUTH_KEY . SECURE_AUTH_KEY )). They still decrypt, and are written
 * in the new format the next time they are saved.
 *
 * @package BosaMiller\Admin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BEW_Crypto {

	const METHOD = 'AES-256-CBC';
	const PREFIX = 'bew2:';

	/**
	 * Encrypt a single string value for storage.
	 *
	 * @param string $value Plaintext value.
	 * @return string|false "bew2:"-prefixed value; empty string for an empty
	 *                       input; false if openssl is unavailable or
	 *                       encryption fails -- callers must treat false as a
	 *                       hard error, never store it as if it were a secret.
	 */
	public static function encrypt( $value ) {
		$value = (string) $value;

		if ( '' === $value ) {
			return '';
		}

		if ( ! function_exists( 'openssl_encrypt' ) ) {
			return false;
		}

		$iv        = random_bytes( 16 );
		$encrypted = openssl_encrypt( $value, self::METHOD, self::key( 'enc' ), OPENSSL_RAW_DATA, $iv );

		if ( false === $encrypted ) {
			return false;
		}

		$mac = hash_hmac( 'sha256', $iv . $encrypted, self::key( 'mac' ), true );

		return self::PREFIX . base64_encode( $iv . $mac . $encrypted ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Decrypt a value produced by encrypt() (either format).
	 *
	 * @param string $encrypted Stored value.
	 * @return string Plaintext value, or empty string on any failure.
	 */
	public static function decrypt( $encrypted ) {
		$encrypted = (string) $encrypted;

		// Fail closed: without openssl nothing can be decrypted.
		if ( '' === $encrypted || ! function_exists( 'openssl_decrypt' ) ) {
			return '';
		}

		if ( 0 === strpos( $encrypted, self::PREFIX ) ) {
			$decoded = base64_decode( substr( $encrypted, strlen( self::PREFIX ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode

			if ( false === $decoded || strlen( $decoded ) < 16 + 32 + 16 ) {
				return '';
			}

			$iv         = substr( $decoded, 0, 16 );
			$mac        = substr( $decoded, 16, 32 );
			$ciphertext = substr( $decoded, 48 );

			if ( ! hash_equals( hash_hmac( 'sha256', $iv . $ciphertext, self::key( 'mac' ), true ), $mac ) ) {
				return '';
			}

			$decrypted = openssl_decrypt( $ciphertext, self::METHOD, self::key( 'enc' ), OPENSSL_RAW_DATA, $iv );

			return false === $decrypted ? '' : $decrypted;
		}

		// Legacy format (before 2.1.5).
		$decoded = base64_decode( $encrypted, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode

		if ( false === $decoded || strlen( $decoded ) < 17 ) {
			return '';
		}

		$decrypted = openssl_decrypt( substr( $decoded, 16 ), self::METHOD, self::key( 'legacy' ), OPENSSL_RAW_DATA, substr( $decoded, 0, 16 ) );

		return false === $decrypted ? '' : $decrypted;
	}

	/**
	 * @param string $purpose 'enc', 'mac' or 'legacy'.
	 * @return string 32 raw bytes.
	 */
	private static function key( $purpose ) {
		$secret = AUTH_KEY . SECURE_AUTH_KEY;

		if ( 'legacy' === $purpose ) {
			return hash( 'sha256', $secret, true );
		}

		return hash_hmac( 'sha256', 'bew-crypto-' . $purpose, $secret, true );
	}
}
