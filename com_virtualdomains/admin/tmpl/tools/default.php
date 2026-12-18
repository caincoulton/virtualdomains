<?php

defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

?>
<div id="j-main-container" class="main-card px-4 py-4">
    <h1><?php echo Text::_('COM_VIRTUALDOMAINS_TRANSFER_TITLE'); ?></h1>
    <p class="lead mt-3"><?php echo Text::_('COM_VIRTUALDOMAINS_TRANSFER_DESCRIPTION'); ?></p>
    <p class="alert alert-warning"><?php echo Text::_('COM_VIRTUALDOMAINS_TRANSFER_WARNING'); ?></p>
    <div class="row">
        <div class="col-lg-6">
            <form action="<?php echo Route::_('index.php?option=com_virtualdomains'); ?>" method="post">
                <fieldset class="options-form border rounded p-3 mb-3">
                    <legend class="h5"><?php echo Text::_('COM_VIRTUALDOMAINS_TRANSFER_EXPORT'); ?></legend>
                    <p><?php echo Text::_('COM_VIRTUALDOMAINS_TRANSFER_EXPORT_DESC'); ?></p>
                    <input type="hidden" name="task" value="virtualdomains.export">
                    <?php echo HTMLHelper::_('form.token'); ?>
                    <button class="btn btn-primary" type="submit"><?php echo Text::_('COM_VIRTUALDOMAINS_TRANSFER_EXPORT'); ?></button>
                </fieldset>
            </form>
        </div>
        <div class="col-lg-6">
            <form action="<?php echo Route::_('index.php?option=com_virtualdomains'); ?>" method="post" enctype="multipart/form-data">
                <fieldset class="options-form border rounded p-3 mb-3">
                    <legend class="h5"><?php echo Text::_('COM_VIRTUALDOMAINS_TRANSFER_IMPORT'); ?></legend>
                    <p><?php echo Text::_('COM_VIRTUALDOMAINS_TRANSFER_IMPORT_DESC'); ?></p>
                    <label for="transfer_file" class="form-label"><?php echo Text::_('COM_VIRTUALDOMAINS_TRANSFER_FILE'); ?></label>
                    <input class="form-control mb-3" type="file" id="transfer_file" name="transfer_file" accept=".json,application/json" required>
                    <input type="hidden" name="task" value="virtualdomains.import">
                    <?php echo HTMLHelper::_('form.token'); ?>
                    <button class="btn btn-primary" type="submit"><?php echo Text::_('COM_VIRTUALDOMAINS_TRANSFER_IMPORT'); ?></button>
                </fieldset>
            </form>
        </div>
    </div>
</div>
