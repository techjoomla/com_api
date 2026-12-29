<?php
/**
 * @package    Com_Api
 * @copyright  Copyright (C) 2009 - 2026 Techjoomla, Tekdi Technologies Pvt. Ltd. All rights reserved.
 * @license    GNU GPLv2 <http://www.gnu.org/licenses/old-licenses/gpl-2.0.html>
 * @link       http://techjoomla.com
 */

defined('_JEXEC') or die('Restricted access');

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\User;
use Firebase\JWT\JWT;

/**
 * Security checks shared by the component and its plugins
 *
 * @since  3.0.3
 */
class ApiSecurity
{
	/**
	 * Life of a login link in seconds
	 */
	const LOGIN_TOKEN_LIFETIME = 300;

	/**
	 * Period, in seconds, in which failed attempts are counted
	 */
	const ATTEMPT_WINDOW = 900;

	/**
	 * Get the active API key of a user. Unpublished keys are never returned.
	 *
	 * @param   int  $userId  User id
	 *
	 * @return  string  The key, or an empty string
	 *
	 * @since   3.0.3
	 */
	public static function getActiveKey($userId)
	{
		$db    = Factory::getDbo();
		$query = $db->getQuery(true)
			->select($db->quoteName('hash'))
			->from($db->quoteName('#__api_keys'))
			->where($db->quoteName('userid') . ' = ' . (int) $userId)
			->where($db->quoteName('state') . ' = 1')
			->where($db->quoteName('hash') . ' <> ' . $db->quote(''))
			->order($db->quoteName('id') . ' ASC');
		$db->setQuery($query, 0, 1);

		return (string) $db->loadResult();
	}

	/**
	 * Check if the user has any API key, in whatever state
	 *
	 * @param   int  $userId  User id
	 *
	 * @return  boolean
	 *
	 * @since   3.0.3
	 */
	public static function hasKey($userId)
	{
		$db    = Factory::getDbo();
		$query = $db->getQuery(true)
			->select('COUNT(*)')
			->from($db->quoteName('#__api_keys'))
			->where($db->quoteName('userid') . ' = ' . (int) $userId);
		$db->setQuery($query);

		return (int) $db->loadResult() > 0;
	}

	/**
	 * Create a login token which expires soon and works once
	 *
	 * @param   int     $userId  User id
	 * @param   string  $key     Active API key of the user
	 *
	 * @return  string
	 *
	 * @since   3.0.3
	 */
	public static function createLoginToken($userId, $key)
	{
		if (!class_exists('Firebase\JWT\JWT'))
		{
			require_once JPATH_SITE . '/components/com_api/vendors/php-jwt/src/JWT.php';
		}

		$now  = time();
		$data = array(
			'id'  => (string) (int) $userId,
			'iat' => $now,
			'exp' => $now + self::LOGIN_TOKEN_LIFETIME,
			'jti' => bin2hex(random_bytes(16))
		);

		return JWT::encode($data, self::getSigningKey($key), 'HS256');
	}

	/**
	 * Validate a login token and mark it as used
	 *
	 * @param   string  $token  Login token
	 *
	 * @return  array|boolean  Array with id and key, false if the token is not acceptable
	 *
	 * @since   3.0.3
	 */
	public static function useLoginToken($token)
	{
		$parts = explode('.', (string) $token);

		if (count($parts) !== 3)
		{
			return false;
		}

		$header  = json_decode(self::base64UrlDecode($parts[0]));
		$payload = json_decode(self::base64UrlDecode($parts[1]));

		// The payload is only trusted after the signature is verified below
		if (!is_object($header) || !isset($header->alg) || $header->alg !== 'HS256'
			|| !is_object($payload) || !isset($payload->id) || !is_scalar($payload->id) || !ctype_digit((string) $payload->id))
		{
			return false;
		}

		$userId = (int) $payload->id;
		$key    = $userId ? self::getActiveKey($userId) : '';

		if ($key === '')
		{
			return false;
		}

		// Verified here because other extensions may have loaded a JWT library with a different decode() method
		$signature = hash_hmac('sha256', $parts[0] . '.' . $parts[1], self::getSigningKey($key), true);

		if (!hash_equals($signature, self::base64UrlDecode($parts[2])))
		{
			return false;
		}

		$now = time();

		if (!isset($payload->exp, $payload->jti) || !is_int($payload->exp) || !is_string($payload->jti)
			|| $payload->exp <= $now || $payload->exp > $now + self::LOGIN_TOKEN_LIFETIME
			|| !preg_match('/^[a-f0-9]{32}$/', $payload->jti))
		{
			return false;
		}

		if (!self::markTokenUsed($payload->jti, $payload->exp))
		{
			return false;
		}

		return array('id' => $userId, 'key' => $key);
	}

	/**
	 * Remember a used token. The primary key makes sure that only one request can win.
	 *
	 * @param   string  $jti      Token id
	 * @param   int     $expires  Expiry time of the token
	 *
	 * @return  boolean  False if the token was already used or could not be saved
	 *
	 * @since   3.0.3
	 */
	private static function markTokenUsed($jti, $expires)
	{
		$db = Factory::getDbo();

		try
		{
			$query = $db->getQuery(true)
				->delete($db->quoteName('#__api_used_tokens'))
				->where($db->quoteName('expires') . ' < ' . time());
			$db->setQuery($query)->execute();

			$query = $db->getQuery(true)
				->insert($db->quoteName('#__api_used_tokens'))
				->columns($db->quoteName(array('jti', 'expires')))
				->values($db->quote($jti) . ', ' . (int) $expires);
			$db->setQuery($query)->execute();
		}
		catch (Exception $e)
		{
			return false;
		}

		return true;
	}

	/**
	 * Signing key for login tokens. It includes the site secret, so an API key alone is not enough to make a token.
	 *
	 * @param   string  $key  API key
	 *
	 * @return  string
	 *
	 * @since   3.0.3
	 */
	private static function getSigningKey($key)
	{
		return hash_hmac('sha256', 'com_api.logintoken.' . trim($key), Factory::getConfig()->get('secret'));
	}

	/**
	 * Decode URL safe base64
	 *
	 * @param   string  $value  Encoded value
	 *
	 * @return  string
	 *
	 * @since   3.0.3
	 */
	private static function base64UrlDecode($value)
	{
		return (string) base64_decode(strtr($value, '-_', '+/'));
	}

	/**
	 * Check if this address has made too many failed attempts
	 *
	 * @return  boolean
	 *
	 * @since   3.0.3
	 */
	public static function isBlocked()
	{
		$limit = (int) ComponentHelper::getParams('com_api')->get('max_failed_attempts', 20);
		$ip    = self::getIp();

		if ($limit <= 0 || $ip === '')
		{
			return false;
		}

		try
		{
			$db    = Factory::getDbo();
			$query = $db->getQuery(true)
				->select($db->quoteName('attempts'))
				->from($db->quoteName('#__api_failed_attempts'))
				->where($db->quoteName('ip_address') . ' = ' . $db->quote($ip))
				->where($db->quoteName('started') . ' > ' . (time() - self::ATTEMPT_WINDOW));
			$db->setQuery($query);

			return (int) $db->loadResult() >= $limit;
		}
		catch (Exception $e)
		{
			// Do not stop the API if the table is missing
			return false;
		}
	}

	/**
	 * Count a failed attempt for this address
	 *
	 * @return  void
	 *
	 * @since   3.0.3
	 */
	public static function addFailure()
	{
		$ip = self::getIp();

		if ($ip === '')
		{
			return;
		}

		try
		{
			$db  = Factory::getDbo();
			$now = time();

			$query = $db->getQuery(true)
				->delete($db->quoteName('#__api_failed_attempts'))
				->where($db->quoteName('started') . ' <= ' . ($now - self::ATTEMPT_WINDOW));
			$db->setQuery($query)->execute();

			$db->setQuery(
				'INSERT INTO ' . $db->quoteName('#__api_failed_attempts')
				. ' (' . implode(', ', $db->quoteName(array('ip_address', 'attempts', 'started'))) . ')'
				. ' VALUES (' . $db->quote($ip) . ', 1, ' . $now . ')'
				. ' ON DUPLICATE KEY UPDATE ' . $db->quoteName('attempts') . ' = ' . $db->quoteName('attempts') . ' + 1'
			)->execute();
		}
		catch (Exception $e)
		{
			return;
		}
	}

	/**
	 * Get the address of the visitor. Forwarded headers are not used because a visitor can fake them.
	 *
	 * @return  string  Empty for a local proxy, as blocking that address would block every visitor
	 *
	 * @since   3.0.3
	 */
	private static function getIp()
	{
		$ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';

		if (!filter_var($ip, FILTER_VALIDATE_IP) || $ip === '::1' || strpos($ip, '127.') === 0)
		{
			return '';
		}

		return $ip;
	}

	/**
	 * Check if a user is a Super User
	 *
	 * @param   int  $userId  User id, current user if null
	 *
	 * @return  boolean
	 *
	 * @since   3.0.3
	 */
	public static function isSuperUser($userId = null)
	{
		$user = $userId === null ? Factory::getUser() : User::getInstance((int) $userId);

		return $user && $user->id && $user->authorise('core.admin');
	}

	/**
	 * Check if the current user may manage a key which belongs to the given user
	 *
	 * @param   int  $ownerId  Owner of the key
	 *
	 * @return  boolean
	 *
	 * @since   3.0.3
	 */
	public static function canManageKeyOf($ownerId)
	{
		return self::isSuperUser() || !(int) $ownerId || !self::isSuperUser($ownerId);
	}

	/**
	 * Hide most of a key
	 *
	 * @param   string  $key  API key
	 *
	 * @return  string
	 *
	 * @since   3.0.3
	 */
	public static function maskKey($key)
	{
		$key = (string) $key;

		if ($key === '')
		{
			return '';
		}

		return (strlen($key) >= 16 ? substr($key, 0, 4) : '') . '********';
	}

	/**
	 * Hide key values in a logged URL
	 *
	 * @param   string  $url  URL
	 *
	 * @return  string
	 *
	 * @since   3.0.3
	 */
	public static function maskUrl($url)
	{
		return preg_replace('/([?&](?:key|logintoken|password|pass|passwd|pwd)=)[^&#]*/i', '$1********', (string) $url);
	}

	/**
	 * Replace the values of the given field names, at every level
	 *
	 * @param   array  $data   Data
	 * @param   array  $names  Lower case field names
	 *
	 * @return  array
	 *
	 * @since   3.0.3
	 */
	public static function redact(array $data, array $names)
	{
		foreach ($data as $name => $value)
		{
			if (in_array(strtolower((string) $name), $names, true))
			{
				$data[$name] = '**REDACTED**';
			}
			elseif (is_array($value))
			{
				$data[$name] = self::redact($value, $names);
			}
		}

		return $data;
	}

	/**
	 * Addresses which may receive the API key from the applogin page: this site and those set in the options
	 *
	 * @return  array
	 *
	 * @since   3.0.3
	 */
	public static function getTrustedOrigins()
	{
		$origins = array(Uri::getInstance()->toString(array('scheme', 'host', 'port')));
		$setting = (string) ComponentHelper::getParams('com_api')->get('app_origins', '');

		foreach (preg_split('/[\s,]+/', $setting, -1, PREG_SPLIT_NO_EMPTY) as $origin)
		{
			$origin = rtrim($origin, '/');

			if (preg_match('#^[a-z][a-z0-9+.\-]*://[a-z0-9.\-]+(:\d+)?$#i', $origin))
			{
				$origins[] = strtolower($origin);
			}
		}

		return array_values(array_unique($origins));
	}

	/**
	 * Check if a redirect stays on this site
	 *
	 * @param   string  $url  URL
	 *
	 * @return  boolean
	 *
	 * @since   3.0.3
	 */
	public static function isSafeRedirect($url)
	{
		// Browsers treat a backslash as a slash and ignore control characters
		if ($url === '' || preg_match('/[\x00-\x20\\\\]/', $url) || strpos($url, '//') === 0)
		{
			return false;
		}

		// Only http and https may be used as a scheme
		if (preg_match('/^[^\/?#]*:/', $url) && !preg_match('#^https?://#i', $url))
		{
			return false;
		}

		return Uri::isInternal($url);
	}
}
