<?php
/**
 * @version		$Id$
 * @copyright	Copyright (C) 2014, Michael Liebler. All rights reserved.
 * @license #http://www.gnu.org/licenses/gpl-2.0.html GNU/GPL
 */
// no direct access
defined('_JEXEC') or die('Restricted access');

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;

/** @var Joomla\CMS\WebAsset\WebAssetManager $wa */
$wa = $this->document->getWebAssetManager();
$wa->useScript('keepalive')
	->useScript('form.validate');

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

		<?php echo HTMLHelper::_('uitab.addTab', 'myTab', 'siteconfig', Text::_( 'COM_VIRTUALDOMAINS_TAB_LABEL_SITE_CONFIG' )); ?>

		<fieldset id="fieldset-associations" class="options-form">
			<legend><?php echo Text::_('COM_VIRTUALDOMAINS_FIELDSET_LABEL_SITE_CONFIG'); ?></legend>
			<div>
				<?php echo $this->form->renderFieldset('siteconfig'); ?>
			</div>
		</fieldset>

		<fieldset id="fieldset-associations" class="options-form">
			<legend><?php echo Text::_('COM_VIRTUALDOMAINS_FIELDSET_LABEL_MAIL'); ?></legend>
			<div>
				<?php echo $this->form->renderFieldset('mail'); ?>
			</div>
		</fieldset>

		<?php echo HTMLHelper::_('uitab.endTab'); ?>

		<?php echo HTMLHelper::_('uitab.addTab', 'myTab', 'metadata', Text::_( 'COM_VIRTUALDOMAINS_TAB_LABEL_METADATA' )); ?>
		<fieldset id="fieldset-associations" class="options-form">
            <legend><?php echo Text::_('COM_VIRTUALDOMAINS_FIELDSET_LABEL_METADATA'); ?></legend>
            <div>
            	<?php echo $this->form->renderFieldset('metadata'); ?>
            </div>
        </fieldset>
		<?php echo HTMLHelper::_('uitab.endTab'); ?>

		<?php echo HTMLHelper::_('uitab.addTab', 'myTab', 'customconfig', Text::_( 'COM_VIRTUALDOMAINS_TAB_LABEL_CUSTOM_CONFIG' )); ?>
		<fieldset id="fieldset-associations" class="options-form">
            <legend><?php echo Text::_('COM_VIRTUALDOMAINS_FIELDSET_LABEL_CUSTOM_CONFIG'); ?></legend>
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
async function loadMenuItems(rootField) {

    const rootId = rootField.value;

    const row = rootField.closest(
        '.subform-repeatable-group'
    );

    if (!row) {
        return;
    }

    const homeField = row.querySelector(
        '[name$="[home_menuid]"]'
    );

    if (!homeField) {
        return;
    }

    const currentValue = homeField.value;

    homeField.innerHTML = '';

    if (!rootId) {
        return;
    }

    const response = await fetch(
        `index.php?option=com_virtualdomains&task=ajax.menuitems&root_id=${rootId}`
    );

    const items = await response.json();

    for (const item of items) {

        const option = new Option(
            item.text,
            item.value
        );

        if (item.value == currentValue) {
            option.selected = true;
        }

        homeField.appendChild(option);
    }
}

document.addEventListener(
    'change',
    async (event) => {

        const rootField = event.target;

        if (
            !rootField.name.endsWith(
                '[vdroot_menuid]'
            )
        ) {
            return;
        }

        await loadMenuItems(rootField);
    }
);

document.addEventListener(
    'DOMContentLoaded',
    async () => {

        const rootFields =
            document.querySelectorAll(
                '[name$="[vdroot_menuid]"]'
            );

        for (const field of rootFields) {
            await loadMenuItems(field);
        }
    }
);
</script>