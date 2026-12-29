<?php
/**
 * @package    Com.Api
 *
 * @copyright  Copyright (C) 2005 - 2017 Techjoomla, Techjoomla Pvt. Ltd. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

// No direct access.
defined('_JEXEC') or die();

use Joomla\CMS\MVC\Controller\AdminController;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;

/**
 * Keys list controller class.
 *
 * @since  1.0
 */
class ApiControllerKeys extends AdminController
{
	/**
	 * Method to get a model object, loading it if required.
	 *
	 * @param   string  $name    The model name. Optional.
	 * @param   string  $prefix  The class prefix. Optional.
	 * @param   array   $config  Configuration array for model. Optional.
	 *
	 * @return  \BaseDatabaseModel|boolean  Model object on success; otherwise false on failure.
	 *
	 * @since   3.0
	 */
	public function getModel($name = 'key', $prefix = 'ApiModel', $config = array())
	{
		$model = parent::getModel($name, $prefix, array('ignore_request' => true));

		return $model;
	}

	/**
	 * Replace the selected keys with new random keys
	 *
	 * @return  void
	 *
	 * @since   3.0.3
	 */
	public function regenerate()
	{
		Session::checkToken() or jexit(Text::_('JINVALID_TOKEN'));

		$ids   = array_filter(array_map('intval', (array) $this->input->get('cid', array(), 'array')));
		$model = $this->getModel();

		if (!Factory::getUser()->authorise('core.edit', 'com_api'))
		{
			$this->setMessage(Text::_('JERROR_ALERTNOAUTHOR'), 'error');
		}
		elseif ($ids && $model->regenerate($ids))
		{
			$this->setMessage(Text::sprintf('COM_API_KEYS_REGENERATED', count($ids)));
		}
		else
		{
			$this->setMessage($model->getError() ? $model->getError() : Text::_('JERROR_NO_ITEMS_SELECTED'), 'error');
		}

		$this->setRedirect('index.php?option=com_api&view=keys');
	}

	/**
	 * Method to save the submitted ordering values for records via AJAX.
	 *
	 * @return  void
	 *
	 * @since   3.0
	 */
	public function saveOrderAjax()
	{
		// Get the input
		$input = Factory::getApplication()->input;
		$pks = $input->post->get('cid', array(), 'array');
		$order = $input->post->get('order', array(), 'array');

		// Sanitize the input
		JArrayHelper::toInteger($pks);
		JArrayHelper::toInteger($order);

		// Get the model
		$model = $this->getModel();

		// Save the ordering
		$return = $model->saveorder($pks, $order);

		if ($return)
		{
			echo "1";
		}

		// Close the application
		Factory::getApplication()->close();
	}
}
