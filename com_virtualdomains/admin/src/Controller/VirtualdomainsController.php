<?php

namespace Janguo\Component\VirtualDomains\Administrator\Controller;

defined('_JEXEC') or die;

use Joomla\CMS\MVC\Controller\AdminController;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;
use Janguo\Component\VirtualDomains\Administrator\Service\DomainTransfer;

/**
 * Virtualdomain list controller class.
 *
 * @package     Joomla.Administrator
 * @subpackage  Virtualdomains
 */
class VirtualDomainsController extends AdminController
{
	private const MAX_TRANSFER_BYTES = 2097152;

	/**
	 * The URL option for the component.
	 *
	 * @var    string
	 * @since  1.6
	 */
	protected $option = 'com_virtualdomains';

	/**
     * Method to get a model object, loading it if required.
     *
     * @param   string  $name    The model name. Optional.
     * @param   string  $prefix  The class prefix. Optional.
     * @param   array   $config  Configuration array for model. Optional.
     *
     * @return  BaseDatabaseModel|boolean  Model object on success; otherwise false on failure.
     *
     * @since   3.0
     */
	public function getModel($name = 'Virtualdomain', $prefix = 'Administrator', $config = array('ignore_request' => true))
	{
		return parent::getModel($name, $prefix, $config);
	}

	public function export(): void
	{
		$this->checkToken();
		$this->checkTransferAccess();

		try {
			$json = (new DomainTransfer(Factory::getContainer()->get(DatabaseInterface::class)))->export();
			if (strlen($json) > self::MAX_TRANSFER_BYTES) {
				throw new \RuntimeException(Text::_('COM_VIRTUALDOMAINS_TRANSFER_TOO_LARGE'));
			}
		} catch (\Throwable $exception) {
			$this->transferError($exception);
			return;
		}

		$this->app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
		$this->app->setHeader('Content-Disposition', 'attachment; filename="virtualdomains.json"', true);
		$this->app->setHeader('Cache-Control', 'no-store, private', true);
		$this->app->sendHeaders();
		echo $json;
		$this->app->close();
	}

	public function import(): void
	{
		$this->checkToken();
		$this->checkTransferAccess();

		try {
			$file = $this->input->files->get('transfer_file');
			if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
				|| !isset($file['tmp_name'], $file['size']) || !is_uploaded_file($file['tmp_name'])
				|| $file['size'] < 1 || $file['size'] > self::MAX_TRANSFER_BYTES) {
				throw new \RuntimeException(Text::_('COM_VIRTUALDOMAINS_TRANSFER_INVALID_FILE'));
			}
			$json = file_get_contents($file['tmp_name']);
			if ($json === false || strlen($json) > self::MAX_TRANSFER_BYTES) {
				throw new \RuntimeException(Text::_('COM_VIRTUALDOMAINS_TRANSFER_INVALID_FILE'));
			}
			$count = (new DomainTransfer(Factory::getContainer()->get(DatabaseInterface::class)))->import($json);
			$this->app->enqueueMessage(Text::sprintf('COM_VIRTUALDOMAINS_TRANSFER_IMPORTED', $count));
			$this->setRedirect('index.php?option=com_virtualdomains&view=tools');
		} catch (\Throwable $exception) {
			$this->transferError($exception);
		}
	}

	private function checkTransferAccess(): void
	{
		if (!$this->app->getIdentity()->authorise('core.admin', 'com_virtualdomains')) {
			throw new \Exception(Text::_('JERROR_ALERTNOAUTHOR'), 403);
		}
	}

	private function transferError(\Throwable $exception): void
	{
		$this->app->enqueueMessage(
			Text::sprintf('COM_VIRTUALDOMAINS_TRANSFER_ERROR', htmlspecialchars($exception->getMessage(), ENT_QUOTES, 'UTF-8')),
			'error'
		);
		$this->setRedirect('index.php?option=com_virtualdomains&view=tools');
	}
}