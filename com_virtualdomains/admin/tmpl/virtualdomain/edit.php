<?php
/**
 * @version		$Id$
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
use Joomla\CMS\Toolbar\ToolbarHelper;

/** @var Joomla\CMS\WebAsset\WebAssetManager $wa */
$wa = $this->document->getWebAssetManager();
$wa->useScript('keepalive')
	->useScript('form.validate');

// Set toolbar items for the page
$edit		= Factory::getApplication()->input->get('edit', true);
$text = !$edit ? Text::_( 'New' ) : Text::_( 'Edit' );
ToolBarHelper::title(   Text::_( 'Virtual Domain' ).': <small><small>[ ' . $text.' ]</small></small>' );
ToolBarHelper::apply('virtualdomain.apply');
ToolBarHelper::save('virtualdomain.save');
ToolBarHelper::save2new('virtualdomain.save2new');
ToolBarHelper::save2copy('virtualdomain.save2copy');
if (!$edit) {
	ToolBarHelper::cancel('virtualdomain.cancel');
} else {
	// for existing items the button is renamed `close`
	ToolBarHelper::cancel( 'virtualdomain.cancel');
}
?>

<form action="<?php echo Route::_('index.php?option=com_virtualdomains&layout=edit&id='.(int) $this->item->id);  ?>" method="post" id="adminForm" name="adminForm" aria-label="<?php echo Text::_('COM_VIRTUALDOMAINS_VIRTUALDOMAIN_FORM_' . ((int) $this->item->id === 0 ? 'NEW' : 'EDIT'), true); ?>" class="form-validate">

	<?php echo LayoutHelper::render('joomla.edit.title_alias', $this); ?>

	<div class="main-card">
		<?php echo HTMLHelper::_('uitab.startTabSet', 'myTab', ['active' => 'details', 'recall' => true, 'breakpoint' => 768]); ?>

		<?php echo HTMLHelper::_('uitab.addTab', 'myTab', 'details', Text::_('Details')); ?>
		<div class="row">
			<div class="col-lg-9">
				<fieldset id="fieldset-associations" class="options-form">
					<legend><?php echo Text::_('Domain Config'); ?></legend>
					<div>
						<?php echo $this->form->renderFieldset('details'); ?>
					</div>
				</fieldset>
			</div>
			<div class="col-lg-3">
				<?php echo $this->form->renderFieldset('details_sidebar'); ?>
			</div>
		</div>
		<?php echo HTMLHelper::_('uitab.endTab'); ?>

		<?php echo HTMLHelper::_('uitab.addTab', 'myTab', 'siteconfig', Text::_( 'Site_Config' )); ?>

		<fieldset id="fieldset-associations" class="options-form">
			<legend><?php echo Text::_('LABEL_SITE_CONFIG'); ?></legend>
			<div>
				<?php echo $this->form->renderFieldset('siteconfig'); ?>
			</div>
		</fieldset>

		<fieldset id="fieldset-associations" class="options-form">
			<legend><?php echo Text::_('LABEL_MAIL'); ?></legend>
			<div>
				<?php echo $this->form->renderFieldset('mail'); ?>
			</div>
		</fieldset>

		<?php echo HTMLHelper::_('uitab.endTab'); ?>

		<?php echo HTMLHelper::_('uitab.addTab', 'myTab', 'metadata', Text::_( 'LABEL_META_DATA' )); ?>
		<fieldset id="fieldset-associations" class="options-form">
            <legend><?php echo Text::_('LABEL_META_DATA'); ?></legend>
            <div>
            	<?php echo $this->form->renderFieldset('metadata'); ?>
            </div>
        </fieldset>
		<?php echo HTMLHelper::_('uitab.endTab'); ?>

		<?php echo HTMLHelper::_('uitab.addTab', 'myTab', 'customconfig', Text::_( 'CUSTOM_CONFIG_TAB_LABEL' )); ?>
		<fieldset id="fieldset-associations" class="options-form">
            <legend><?php echo Text::_('CUSTOM_CONFIG_TAB_LABEL'); ?></legend>
            <div>
            	<?php echo $this->form->renderFieldset('customconfig'); ?>
            </div>
        </fieldset>
		<?php echo HTMLHelper::_('uitab.endTab'); ?>

		<?php echo HTMLHelper::_('uitab.endTabSet'); ?>
	</div>

	<input type="hidden" name="task" value="" />
	<?php echo HTMLHelper::_( 'form.token' ); ?>
</form>

<script>
document.addEventListener('DOMContentLoaded', () => {

    const rootField = document.getElementById('jform_vdroot_menuid');
    const menuField = document.getElementById('jform_menuid');

    async function loadMenuItems() {

        const rootId = rootField.value;

        menuField.innerHTML = '';

        if (!rootId) {
            return;
        }

        const response = await fetch(
            `index.php?option=com_virtualdomains&task=ajax.menuitems&root_id=${rootId}`
        );

        const items = await response.json();

        for (const item of items) {
            menuField.appendChild(
                new Option(item.text, item.value)
            );
        }
    }

    rootField.addEventListener('change', loadMenuItems);

    loadMenuItems();
});
</script>