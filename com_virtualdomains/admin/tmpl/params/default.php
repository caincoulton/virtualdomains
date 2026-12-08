<?php
/**
 * @version		$Id: default.php 147 2013-10-06 08:58:34Z michel $
 * @copyright	Copyright (C) 2014, Michael Liebler. All rights reserved.
 * @license #http://www.gnu.org/licenses/gpl-2.0.html GNU/GPL
 */
// no direct access
defined('_JEXEC') or die('Restricted access');

use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;

/** @var \Janguo\Component\VirtualDomains\Administrator\View\Params\HtmlView $this */

/** @var \Joomla\CMS\WebAsset\WebAssetManager $wa */
$wa = $this->getDocument()->getWebAssetManager();
$wa->useScript('table.columns')
    ->useScript('multiselect');

$user      = $this->getCurrentUser();
$userId    = $user->id;
$listOrder	= $this->escape($this->state->get('list.ordering'));
$listDirn	= $this->escape($this->state->get('list.direction'));
$saveOrder	= $listOrder == 'a.ordering';

if ($saveOrder)
{
	$saveOrderingUrl = 'index.php?option=com_virtualdomains&task=params.saveOrderAjax&tmpl=component&' . Session::getFormToken() . '=1';
}

?>

<form action="<?php echo Route::_('index.php?option=com_virtualdomains&view=params');?>"
	method="post" name="adminForm" id="adminForm">

	<div class="row">
		<div class="col-md-12">

			<div id="j-main-container" class="j-main-container">

				<?php
					// Search tools bar
					echo LayoutHelper::render('joomla.searchtools.default', array('view' => $this));
				?>

				<?php if (empty($this->items)) : ?> 
					<div class="alert alert-info">
						<span class="icon-info-circle" aria-hidden="true"></span><span class="visually-hidden"><?php echo Text::_('INFO'); ?></span>
						<?php echo Text::_('JGLOBAL_NO_MATCHING_RESULTS'); ?>
					</div>
				<?php else : ?>
					<table class="adminlist table table-striped" id="paramList">
						<caption class="visually-hidden">
                            <?php echo Text::_('COM_VIRTUALDOMAINS_VIRTUALDOMAINS_TABLE_CAPTION'); ?>,
                            <span id="orderedBy"><?php echo Text::_('JGLOBAL_SORTED_BY'); ?> </span>,
                            <span id="filteredBy"><?php echo Text::_('JGLOBAL_FILTERED_BY'); ?></span>
                        </caption>
						<thead>
							<tr>
								<td class="w-1 text-center">
                                    <?php echo HTMLHelper::_('grid.checkall'); ?>
                                </td>
								<th scope="col">
									<?php echo HTMLHelper::_('grid.sort', 'Name', 'a.name', $listDirn, $listOrder ); ?>
								</th>
								<th scope="col" class="w-5 d-none d-md-table-cell">
                                    <?php echo HTMLHelper::_('searchtools.sort', 'JGRID_HEADING_ID', 'a.id', $listDirn, $listOrder); ?>
                                </th>
							</tr>
						</thead>
						<tbody>
						<?php

							foreach ($this->items as $i => $item) :
													
								$canCreate  = $user->authorise('core.create');
								$canEdit    = $user->authorise('core.edit');
								$canChange  = $user->authorise('core.edit.state');
						?>
							<tr class="row<?php echo $i % 2; ?>"">

								<td class="text-center">
                                    <?php echo HTMLHelper::_('grid.id', $i, $item->id, false, 'cid', 'cb', $item->name); ?>
                                </td>

								<td class="nowrap has-context">
									<?php if ($canEdit) : ?>
									<a href="<?php echo Route::_( 'index.php?option=com_virtualdomains&view=param&task=param.edit&id='. $item->id ) ?>"> 
										<?php echo $this->escape($item->name); ?>
									</a>
									<?php else : ?>
										<?php echo $this->escape($item->name); ?>
									<?php endif; ?>
								</td>

								<td><?php echo $item->id; ?></td>
							</tr>
							<?php

							endforeach;
						?>	
						</tbody>
					</table>

					<?php // Load the pagination. ?>
                    <?php echo $this->pagination->getListFooter(); ?>
				<?php endif; ?>
				
				
				<input type="hidden" name="task" value="" /> 
				<input type="hidden" name="boxchecked" value="0" /> 
				<?php echo HTMLHelper::_( 'form.token' ); ?>
			</div>
		</div>
	</div>
</form>
