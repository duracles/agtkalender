<?php
declare(strict_types=1);

namespace OCA\AgtKalender\Controller;

use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;
use OCP\Util;

class PageController extends Controller {
    public function __construct(IRequest $request) {
        parent::__construct('agtkalender', $request);
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function index(): TemplateResponse {
        Util::addScript('agtkalender', 'app');
        Util::addStyle('agtkalender', 'app');
        return new TemplateResponse('agtkalender', 'main');
    }
}
