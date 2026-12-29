<?php
/**
 * @package    Com.Api
 *
 * @copyright  Copyright (C) 2005 - 2017 Techjoomla, Techjoomla Pvt. Ltd. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die();

use Joomla\CMS\MVC\Model\ListModel;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\CMS\Factory;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\Data\DataObject;
use Joomla\CMS\Table\Table;

require_once JPATH_SITE . '/components/com_api/libraries/security.php';


/**
 * Methods supporting a list of log records.
 *
 * @since  1.0
 */
class ApiModelLogs extends ListModel
{
	/**
	 * Constructor.
	 *
	 * @param   array  $config  An optional associative array of configuration settings.
	 *
	 * @see     \BaseDatabaseModel
	 * @since   1.6
	 */
	public function __construct($config = array())
	{
		if (empty($config['filter_fields']))
		{
			$config['filter_fields'] = array(
				'user', 'u.name', 'hash', 'a.hash', 'ip_address', 'a.ip_address', 'time', 'a.time', 'request_method', 'a.request_method'
			);
		}

		// Sorting by the key would let others work out its value
		if (!ApiSecurity::isSuperUser())
		{
			$config['filter_fields'] = array_diff($config['filter_fields'], array('hash', 'a.hash'));
		}

		parent::__construct($config);
	}

	/**
	 * Method to auto-populate the model state.
	 *
	 * This method should only be called once per instantiation and is designed
	 * to be called on the first call to the getState() method unless the model
	 * configuration flag to ignore the request is set.
	 *
	 * Note. Calling getState in this method will result in recursion.
	 *
	 * @param   string  $ordering   An optional ordering field.
	 * @param   string  $direction  An optional direction (asc|desc).
	 *
	 * @return  void
	 *
	 * @since   1.6
	 */
	protected function populateState($ordering = null, $direction = null)
	{
		// Initialise variables.
		$app = Factory::getApplication('administrator');

		// Load the filter state.
		$search = $app->getUserStateFromRequest($this->context . '.filter.search', 'filter_search');
		$this->setState('filter.search', $search);

		$published = $app->getUserStateFromRequest($this->context . '.filter.state', 'filter_published', '', 'string');
		$this->setState('filter.state', $published);

		// Load the parameters.
		$params = ComponentHelper::getParams('com_api');
		$this->setState('params', $params);

		// List state information.
		parent::populateState('a.time', 'desc');
	}

	/**
	 * Method to get a store id based on model configuration state.
	 *
	 * This is necessary because the model is used by the component and
	 * different modules that might need different sets of data or different
	 * ordering requirements.
	 *
	 * @param   string  $id  A prefix for the store id.
	 *
	 * @return  string  A store id.
	 *
	 * @since   1.6
	 */
	protected function getStoreId($id = '')
	{
		// Compile the store id.
		$id .= ':' . $this->getState('filter.search');
		$id .= ':' . $this->getState('filter.state');

		return parent::getStoreId($id);
	}

	/**
	 * Build an SQL query to load the list data.
	 *
	 * @return  DataObjectbaseQuery
	 *
	 * @since   1.6
	 */
	protected function getListQuery()
	{
		// Create a new query object.
		$db = $this->getDbo();
		$query = $db->getQuery(true);

		// Select the required fields from the table.
		$query->select($this->getState('list.select', 'DISTINCT a.*'));
		$query->from('`#__api_logs` AS a');
		$query->join('LEFT', $db->quoteName('#__api_keys', 'k') . ' ON a.hash=k.hash');
		$query->join('LEFT', $db->quoteName('#__users', 'u') . ' ON k.userid=u.id');
		$query->select('u.name, u.id AS uid');

		// Filter by search in title
		$search = $this->getState('filter.search');

		if (! empty($search))
		{
			if (substr($search, 0, 3) == 'uid')
			{
				$query->where('u.id = ' . (int) substr($search, 4));
			}
			elseif (substr($search, 0, 2) == 'ip')
			{
				$query->where('a.ip_address = ' . $db->Quote(substr($search, 3)));
			}
			elseif (substr($search, 0, 14) == 'request_method')
			{
				$query->where('a.request_method = ' . $db->quote(substr($search, 15)));
			}
			else
			{
				$search = $db->Quote('%' . $db->escape($search, true) . '%');
				$where  = 'u.name LIKE ' . $search;

				// Old rows can hold keys in these columns, so searching them would let others work out a key
				if (ApiSecurity::isSuperUser())
				{
					$where .= ' OR a.request LIKE ' . $search . ' OR a.post_data LIKE ' . $search . ' OR a.hash LIKE ' . $search;
				}

				$query->where('( ' . $where . ' )');
			}
		}

		// Add the list ordering clause.
		$orderCol = $this->state->get('list.ordering');
		$orderDirn = $this->state->get('list.direction');

		if ($orderCol && $orderDirn)
		{
			$query->order($db->escape($orderCol . ' ' . $orderDirn));
		}

		return $query;
	}

	/**
	 * Method to delete one or more records.
	 *
	 * @param   array  $cid  An array of record primary keys.
	 *
	 * @return  boolean  True if successful, false if an error occurs.
	 *
	 * @since   1.6
	 */
	public function delete($cid)
	{
		$table = Table::getInstance('Log', 'ApiTable');

		foreach ($cid as $id)
		{
			return $table->delete($id);
		}
	}
}
