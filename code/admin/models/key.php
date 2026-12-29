<?php
/**
 * @package    Com.Api
 *
 * @copyright  Copyright (C) 2005 - 2017 Techjoomla, Techjoomla Pvt. Ltd. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

// No direct access.
defined('_JEXEC') or die();

use Joomla\CMS\MVC\Model\AdminModel;
use Joomla\CMS\Table\Table;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;

require_once JPATH_SITE . '/components/com_api/libraries/security.php';

/**
 * Api model.
 *
 * @since  1.0
 */
class ApiModelKey extends AdminModel
{
	/**
	 * The prefix to use with controller messages.
	 *
	 * @var    string
	 * @since  1.0
	 */
	protected $textPrefix = 'COM_API';

	/**
	 * Method to get a table object, load it if necessary.
	 *
	 * @param   string  $type    The table name. Optional.
	 * @param   string  $prefix  The class prefix. Optional.
	 * @param   array   $config  Configuration array for model. Optional.
	 *
	 * @return  \Table  A \Table object
	 *
	 * @since   3.0
	 * @throws  \Exception
	 */
	public function getTable($type = 'Key', $prefix = 'ApiTable', $config = array())
	{
		return Table::getInstance($type, $prefix, $config);
	}

	/**
	 * Abstract method for getting the form from the model.
	 *
	 * @param   array    $data      Data for the form.
	 * @param   boolean  $loadData  True if the form is to load its own data (default case), false if not.
	 *
	 * @return  \Form|boolean  A \Form object on success, false on failure
	 *
	 * @since   1.6
	 */
	public function getForm($data = array(), $loadData = true)
	{
		// Initialise variables.
		$app = Factory::getApplication();

		// Get the form.
		$form = $this->loadForm('com_api.key', 'key', array('control' => 'jform', 'load_data' => $loadData));

		if (empty($form))
		{
			return false;
		}

		return $form;
	}

	/**
	 * Method to get the data that should be injected in the form.
	 *
	 * @return  array  The default data is an empty array.
	 *
	 * @since   1.6
	 */
	protected function loadFormData()
	{
		// Check the session for previously entered form data.
		$data = Factory::getApplication()->getUserState('com_api.edit.key.data', array());

		if (empty($data))
		{
			$data = $this->getItem();
		}

		return $data;
	}

	/**
	 * Method to save the form data.
	 *
	 * @param   array  $data  The form data.
	 *
	 * @return  boolean  True on success, False on error.
	 *
	 * @since   3.0.3
	 */
	public function save($data)
	{
		if (!Factory::getApplication()->isClient('administrator'))
		{
			return parent::save($data);
		}

		$table = $this->getTable();
		$id    = isset($data['id']) ? (int) $data['id'] : 0;
		$isNew = !$id || !$table->load($id);
		$owner = isset($data['userid']) ? (int) $data['userid'] : (int) $table->userid;

		// Check both the present and the new owner of the key
		if (!ApiSecurity::canManageKeyOf($owner) || (!$isNew && !ApiSecurity::canManageKeyOf($table->userid)))
		{
			$this->setError(Text::_('COM_API_SUPER_USER_KEY_DENIED'));

			return false;
		}

		// A key is always made by the system. For an existing key the saved value is kept.
		unset($data['hash']);

		if (!parent::save($data))
		{
			return false;
		}

		if ($isNew && $table->load((int) $this->getState($this->getName() . '.id')))
		{
			$this->showOnce($table->hash);
		}

		return true;
	}

	/**
	 * Replace keys with new random keys
	 *
	 * @param   array  $ids  Key record ids
	 *
	 * @return  boolean
	 *
	 * @since   3.0.3
	 */
	public function regenerate(array $ids)
	{
		$tables = array();

		// Check all records first, so that either all or none are changed
		foreach ($ids as $id)
		{
			$table = $this->getTable();

			if (!$table->load((int) $id) || !ApiSecurity::canManageKeyOf($table->userid))
			{
				$this->setError(Text::_('COM_API_SUPER_USER_KEY_DENIED'));

				return false;
			}

			$tables[] = $table;
		}

		foreach ($tables as $table)
		{
			// An empty key is filled with a new random key by the table
			$table->hash = '';

			if (!$table->store())
			{
				$this->setError($table->getError());

				return false;
			}
		}

		if (count($tables) === 1)
		{
			$this->showOnce($tables[0]->hash);
		}

		return true;
	}

	/**
	 * Show a new key to the person who made it. Lists show only a part of the key.
	 *
	 * @param   string  $key  API key
	 *
	 * @return  void
	 *
	 * @since   3.0.3
	 */
	private function showOnce($key)
	{
		Factory::getApplication()->enqueueMessage(Text::sprintf('COM_API_NEW_KEY_SHOWN_ONCE', $key), 'notice');
	}

	/**
	 * Method to test whether a record can be deleted.
	 *
	 * @param   object  $record  A record object.
	 *
	 * @return  boolean
	 *
	 * @since   3.0.3
	 */
	protected function canDelete($record)
	{
		return ApiSecurity::canManageKeyOf($record->userid) && parent::canDelete($record);
	}

	/**
	 * Method to test whether a record can have its state changed.
	 *
	 * @param   object  $record  A record object.
	 *
	 * @return  boolean
	 *
	 * @since   3.0.3
	 */
	protected function canEditState($record)
	{
		return ApiSecurity::canManageKeyOf(isset($record->userid) ? $record->userid : 0) && parent::canEditState($record);
	}
}
