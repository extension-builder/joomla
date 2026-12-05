<?php
/**
 * @package    Joomla.Component.Builder
 *
 * @created    4th September 2022
 * @author     Llewellyn van der Merwe <https://dev.vdm.io>
 * @git        Joomla Component Builder <https://git.vdm.dev/joomla/Component-Builder>
 * @copyright  Copyright (C) 2015 Vast Development Method. All rights reserved.
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

// No direct access to this JCB template file (EVER)
defined('_JCB_TEMPLATE') or die;
?>
###BOM###

use Joomla\CMS\Language\Text;

\defined('_JEXEC') or die;###LICENSE_LOCKED_DEFINED###

?>
<tr>
	<td colspan="###LISTCOLNR###">
		<nav aria-label="<?php echo Text::_('JLIB_HTML_PAGINATION'); ?>">
			<?php if ($this->siteModalStart > 0): ?>
				<a rel="prev" href="<?php echo $this->siteModalUrl($this->siteModalPrevious); ?>"><?php echo Text::_('JPREV'); ?></a>
			<?php endif; ?>
			<?php if ($this->siteModalNext): ?>
				<a rel="next" href="<?php echo $this->siteModalUrl($this->siteModalNext); ?>"><?php echo Text::_('JNEXT'); ?></a>
			<?php endif; ?>
		</nav>
	</td>
</tr>
