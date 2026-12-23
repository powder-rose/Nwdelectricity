<?php
/**
 * @package    DIAFAN.CMS
 *
 * @author     diafan.ru
 * @version    6.0
 * @license    http://www.diafan.ru/license.html
 * @copyright  Copyright (c) 2003-2018 OOO «Диафан» (http://www.diafan.ru/)
 */

if (! defined('DIAFAN'))
{
	$path = __FILE__;
	while(! file_exists($path.'/includes/404.php'))
	{
		$parent = dirname($path);
		if($parent == $path) exit;
		$path = $parent;
	}
	include $path.'/includes/404.php';
}

/**
 * Session
 *
 * Работа с сессиями в пользовательской части
 */
class Session extends Diafan implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
	/*
	 * @var string название сессии
	 */
	public $name;

	/*
	 * @var string идентификатор сессии
	 */
	public $id;

	const RETENTION_SECONDS = 604800;
	// IDs validated or destroyed during this request must never be recreated
	// by a late write after logout, rotation or concurrent cleanup.
	private $knownIds = array();
	private $shutdownRegistered = false;

	/**
	 * Стартует сессию
	 *
	 * @return void
	 */
	public function init()
	{
		if (session_status() === PHP_SESSION_ACTIVE)
		{
			throw new RuntimeException('Unexpected active CMS session');
		}
		ini_set("session.gc_divisor", 1000);
		ini_set("session.gc_probability", 1);
		foreach (array('session.use_strict_mode'=>'1', 'session.use_cookies'=>'1',
			'session.use_only_cookies'=>'1', 'session.use_trans_sid'=>'0') as $option=>$value)
		{
			if (ini_set($option, $value) === false || ini_get($option) !== $value)
			{
				throw new RuntimeException('Cannot configure CMS session');
			}
		}
		$params = session_get_cookie_params();
		$params['domain'] = '';
		if(MOBILE_VERSION && defined('MOBILE_SUBDOMAIN') && MOBILE_SUBDOMAIN)
		{
			$params['domain'] = '.'.$this->HTTP_HOST();
		}
		$params['secure'] = (defined('IS_HTTPS') && IS_HTTPS) ||
			(! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
		$params['httponly'] = true;
		$params['samesite'] = 'Lax';
		if (! session_set_cookie_params($params))
		{
			throw new RuntimeException('Cannot configure CMS session cookie');
		}

		session_cache_limiter('private_no_expire');
		$this->name = 'SESS'.md5($this->HTTP_HOST() . REVATIVE_PATH);
		if (session_name($this->name) === false || ! session_set_save_handler($this, false))
		{
			throw new RuntimeException('Cannot configure CMS session handler');
		}
		$this->duration();
		if (! session_start())
		{
			throw new RuntimeException('Cannot start CMS session');
		}
		$this->id = session_id();
	}

	/**
	 * Открывает сессию
	 *
	 * @return boolean true
	 */
	public function open($path = '', $name = ''): bool
	{
		return true;
	}

	/**
	 * Закрывает сессию освобождает ресурсы
	 *
	 * @return boolean true
	 */
	public function close(): bool
	{
		return true;
	}

	// Keep ordinary stored values compatible with existing sessions. Bound
	// unusual headers to the legacy VARCHAR(255) and valid UTF-8; the hash
	// is only a consistent comparison value, not an authentication factor.
	private function userAgent()
	{
		$agent = (string) getenv('HTTP_USER_AGENT');
		if (strlen($agent) > 255 || preg_match('//u', $agent) !== 1 || strpos($agent, 'nwd-sha256:') === 0)
		{
			return 'nwd-sha256:'.hash('sha256', $agent);
		}
		return $agent;
	}

	/**
	 * Strict mode for the actual database-backed handler, including UA and
	 * retention checks. A client-supplied unknown ID is not a new session.
	 */
	public function validateId($key): bool
	{
		if (! is_string($key) || ! preg_match('/^[a-zA-Z0-9,-]{1,64}$/D', $key))
		{
			return false;
		}
		$row = DB::query_fetch_array("SELECT session_id, user_agent, timestamp FROM {sessions} WHERE session_id='%s'", $key);
		if (! $row || $row['session_id'] !== $key || $row['user_agent'] !== $this->userAgent() ||
			(int) $row['timestamp'] < time() - self::RETENTION_SECONDS)
		{
			return false;
		}
		$this->knownIds[$key] = true;
		return true;
	}

	/**
	 * Read a validated existing session; PHP-created IDs start empty.
	 */
	public function read($key): string
	{
		if (! $this->shutdownRegistered)
		{
			Dev::register_shutdown_function('session_write_close');
			$this->shutdownRegistered = true;
		}
		if (! isset($this->knownIds[$key]))
		{
			return '';
		}
		$agent = $this->userAgent();
		$cutoff = time() - self::RETENTION_SECONDS;
		$user = DB::query_fetch_object("SELECT u.*, s.* FROM {users} u INNER JOIN {sessions} s ON u.id=s.user_id"
		    ." WHERE s.session_id='%s' AND s.user_agent='%s' AND s.timestamp>=%d AND u.trash='0' AND u.act='1'",
		    $key, $agent, $cutoff);
		if ($user && $user->id > 0)
		{
			$this->diafan->_users->set($user, true);
			return (string) $user->session;
		}
		// Do not restore the payload of a disabled/deleted user as a guest.
		$session = DB::query_result("SELECT session FROM {sessions} WHERE session_id='%s' AND user_agent='%s' AND timestamp>=%d AND user_id=0 LIMIT 1",
			$key, $agent, $cutoff);
		return (string) $session;
	}

	/**
	 * Persist even an empty anonymous session so strict mode does not break
	 * cookie continuity, guest forms or CMS state keyed by the session ID.
	 */
	public function write($key, $value): bool
	{
		$agent = $this->userAgent();
		$row = DB::query_fetch_array("SELECT session_id, user_agent, timestamp FROM {sessions} WHERE session_id='%s'", $key);
		if ($row)
		{
			// An ID collision or different browser must not delete/replace this row.
			if ($row['session_id'] !== $key || $row['user_agent'] !== $agent)
			{
				return false;
			}
			return DB::query("UPDATE {sessions} SET user_id=%d, session='%s', timestamp=%d, hostname='%s' WHERE session_id='%s' AND user_agent='%s'",
				$this->diafan->_users->id, $value, time(), getenv('REMOTE_ADDR'), $key, $agent) !== false;
		}
		if (isset($this->knownIds[$key]))
		{
			return true; // An existing ID was revoked; never recreate it.
		}
		if (DB::query("INSERT INTO {sessions} (session_id, user_id, hostname, user_agent, session, timestamp)"
			." VALUES ('%s', %d, '%s', '%s', '%s', %d)",
			$key, $this->diafan->_users->id, getenv("REMOTE_ADDR"), $agent, $value, time()) === false)
		{
			return false;
		}
		$this->knownIds[$key] = true;
		return true;
	}

	public function updateTimestamp($key, $value): bool
	{
		// PHP lazy-write may see identical serialized data even when user_id
		// changed (login). Persist both pieces of state through one path.
		return $this->write($key, $value);
	}

	/**
	 * Rotate before granting a new identity. The native destroy callback
	 * deletes only the old database row, not the current in-memory payload.
	 */
	public function rotateForLogin()
	{
		if (session_status() !== PHP_SESSION_ACTIVE || session_name() !== $this->name ||
			$this->id !== session_id() || $this->id === '')
		{
			throw new RuntimeException('CMS session not active at login');
		}
		$previous = $this->id;
		if (! session_regenerate_id(true) || session_id() === $previous)
		{
			throw new RuntimeException('Cannot rotate CMS session');
		}
		$this->id = session_id();
	}

	/**
	 * Чистит мусор - удаляет сессии старше 7 дней
	 * @return int
	 */
	public function gc($max_lifetime = 0): int
	{
		DB::query("DELETE FROM {sessions} WHERE timestamp<%d", time() - self::RETENTION_SECONDS);
		return (int) DB::affected_rows();
	}

	/**
	 * Удаляет ссессию
	 * @param string $key идентификатор сессии
	 * @return void
	 */
	public function destroy($key = ''): bool
	{
		if ($key === '')
		{
			return $this->logout();
		}
		// PHP calls this during session_regenerate_id(true) as well as
		// session_destroy(). Never clear the new identity or payload here.
		$this->knownIds[$key] = true;
		return DB::query("DELETE FROM {sessions} WHERE session_id='%s' AND user_agent='%s'", $key, $this->userAgent()) !== false;
	}

	private function logout(): bool
	{
		$active = session_status() === PHP_SESSION_ACTIVE;
		if ($active && session_name() !== $this->name)
		{
			throw new RuntimeException('Cannot logout a foreign session');
		}
		if (! $this->id || ! $this->name)
		{
			throw new RuntimeException('CMS session not initialized');
		}
		$_SESSION = array();
		if (method_exists($this->diafan->_users, 'clearIdentity'))
		{
			$this->diafan->_users->clearIdentity();
		}
		else
		{
			// Compatible with the previous Users_inc during file-by-file rollout.
			$this->diafan->_users->id = 0;
		}
		$removed = $active ? session_destroy() : $this->destroy($this->id);
		$params = session_get_cookie_params();
		unset($params['lifetime']);
		$params['expires'] = time() - 3600;
		$cookieRemoved = setcookie($this->name, '', $params);
		unset($_COOKIE[$this->name]);
		$this->id = '';
		if (! $removed || ! $cookieRemoved)
		{
			throw new RuntimeException('Cannot complete CMS logout');
		}
		return true;
	}

	/**
	 * Определяет продолжительность сессии
	 *
	 * @return void
	 */
	public function duration()
	{
		if (! empty($_POST['action']) && $_POST['action'] == 'auth')
		{
			if(! empty($_POST['not_my_computer']))
			{
				$duration = 0;
			}
			else
			{
				$duration = 1209600;
			}
			$params = session_get_cookie_params();
			if($params['lifetime'] != $duration)
			{
				$params['lifetime'] = $duration;
				if (! session_set_cookie_params($params))
				{
					throw new RuntimeException('Cannot configure CMS session lifetime');
				}
			}
		}
	}

	public function prepare($config = '')
	{
		if($config)
		{
			return $config;
		}
	}

	/**
	 * Возвращает доменное имя
	 *
	 * @return void
	 */
	public function HTTP_HOST()
	{
		$domain = getenv('HTTP_HOST');
		if(defined('MAIN_DOMAIN'))
		{
			Custom::inc('plugins/idna.php');
			$IDN = new idna_convert(array('idn_version' => '2008'));
			$domain = $IDN->encode(MAIN_DOMAIN);
			$domain = $domain ? $domain : getenv("HTTP_HOST");
		}
		return $domain;
	}
}
