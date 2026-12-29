<?php
/**
 * @package    API
 * @copyright  Copyright (C) 2009-2020 Techjoomla, Tekdi Technologies Pvt. Ltd. All rights reserved.
 * @license    GNU GPLv2 <http://www.gnu.org/licenses/old-licenses/gpl-2.0.html>
 * @link       http://techjoomla.com
 * Work derived from the original RESTful API by Techjoomla (https://github.com/techjoomla/Joomla-REST-API)
 * and the com_api extension by Brian Edgerton (http://www.edgewebworks.com)
 */

defined('_JEXEC') or die('Restricted access');

use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Session\Session;

$base_url = Uri::base();
$formToken = Session::getFormToken();
$url = base64_encode($base_url.'tjlogin-registration');
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

?>

<script type="text/javascript">

	// Only these addresses may receive the key. Set them in the API component options.
	const trustedOrigins = <?php echo json_encode($this->trustedOrigins, $jsonFlags); ?>;

	window.addEventListener('load', function () {
		const message = JSON.stringify(<?php echo json_encode($this->keyObj, $jsonFlags); ?>);

		// The browser delivers the message only if the parent page has the given address
		trustedOrigins.forEach(function (origin) {
			parent.postMessage(message, origin);
		});
	});
	window.addEventListener("message",function(e) {
		if (trustedOrigins.indexOf(e.origin) === -1)
		{
			return;
		}

		let msgData = null;

		try {
			msgData = JSON.parse(e.data);
		} catch (error) {
			return;
		}

		if(msgData && msgData.message=="user_registered_in_app")
		{
			window.location = "<?php echo $base_url;?>?option=com_users&task=user.logout&<?php echo $formToken;?>=1&return=<?php echo $url;?>";
			//window.location ="<?php //echo $base_url;?>/tjlogin-registration";
		}
	}, false);

</script>
