<?php
/**
 * @package     API
 * @subpackage  System.tjtokenlogin
 *
 * @copyright   Copyright (C) 2009 - 2019 Techjoomla. All rights reserved.
 * @license     http://www.gnu.org/licenses/gpl-2.0.html GNU/GPL
 */

defined('_JEXEC') or die('Unauthorized Access');

use Joomla\CMS\Filesystem\File;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;

$apiSecurityPath = JPATH_SITE . '/components/com_api/libraries/security.php';

if (!File::exists($apiSecurityPath))
{
	return;
}

JLoader::register('ApiSecurity', $apiSecurityPath);

/**
 * Class for Tjtokenlogin System Plugin
 *
 * @since  1.0.0
 */
class PlgSystemTjtokenlogin extends CMSPlugin
{
	/**
	 * Application object.
	 *
	 * @var    CMSApplication
	 * @since  1.0.0
	 */
	protected $app;

	/**
	 * Valiate JWT token method to run onAfterInitialise
	 * Only purpose is to initialise the login authentication process if a cookie is present
	 *
	 * @return  void
	 *
	 * @since   1.0.0
	 */
	public function onAfterInitialise()
	{
		// Get the application if not done by JPlugin. This may happen during upgrades from Joomla 2.5.
		if (!$this->app)
		{
			$this->app = Factory::getApplication();
		}

		// No remember me for admin.
		if ($this->app->isClient('administrator'))
		{
			return;
		}

		// Get logintoken
		$input      = Factory::getApplication()->input;
		$loginToken = $input->get->get('logintoken', '', 'STRING');

		// If loginToken is not set, return
		if (!$loginToken)
		{
			return false;
		}

		if (ApiSecurity::isBlocked())
		{
			return false;
		}

		// Checks the signature, the expiry and the state of the key. A token works only once.
		$credentials = ApiSecurity::useLoginToken($loginToken);

		if ($credentials === false)
		{
			ApiSecurity::addFailure();

			return false;
		}

		if ($this->app->login($credentials, array('silent' => true)) !== true)
		{
			return false;
		}

		$redirect = base64_decode($input->get->get('redirect', '', 'STRING'));

		// Redirect only inside this site
		if (!ApiSecurity::isSafeRedirect($redirect))
		{
			$redirect = Uri::root();
		}

		$this->app->redirect(Route::_($redirect, false));
	}
}
