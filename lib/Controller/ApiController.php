<?php
declare(strict_types=1);

namespace OCA\AgtKalender\Controller;

use InvalidArgumentException;
use OCA\AgtKalender\Service\BookingService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

class ApiController extends Controller {
    public function __construct(IRequest $request, private BookingService $service, private LoggerInterface $logger) {
        parent::__construct('agtkalender', $request);
    }

    private function run(callable $fn): DataResponse {
        try { return new DataResponse($fn()); }
        catch (InvalidArgumentException $e) { return new DataResponse(['error' => $e->getMessage()], 400); }
        catch (RuntimeException $e) { return new DataResponse(['error' => $e->getMessage()], 403); }
        catch (Throwable $e) {
            $this->logger->error('AGT-Kalender-Anfrage fehlgeschlagen', ['app' => 'agtkalender', 'exception' => $e]);
            return new DataResponse(['error' => 'Die Anfrage konnte nicht abgeschlossen werden.'], 500);
        }
    }

    #[NoAdminRequired]
    public function overview(): DataResponse { return $this->run(fn() => $this->service->overview()); }
    #[NoAdminRequired]
    public function groups(): DataResponse { return $this->run(fn() => $this->service->searchGroups((string)$this->request->getParam('query', ''))); }
    #[NoAdminRequired]
    public function book(): DataResponse { return $this->run(fn() => $this->service->book($this->request->getParams())); }
    #[NoAdminRequired]
    public function changeQuantity(int $id): DataResponse { return $this->run(fn() => $this->service->changeQuantity($id, (string)$this->request->getParam('quantity', ''))); }
    #[NoAdminRequired]
    public function cancel(int $id): DataResponse { return $this->run(fn() => $this->service->cancel($id, (string)$this->request->getParam('reason', ''))); }
    #[NoAdminRequired]
    public function settings(): DataResponse { return $this->run(function () { $this->service->settings($this->request->getParams()); return ['ok' => true]; }); }
    #[NoAdminRequired]
    public function department(): DataResponse { return $this->run(function () { $this->service->saveDepartment($this->request->getParams()); return ['ok' => true]; }); }
    #[NoAdminRequired]
    public function deleteDepartment(int $id): DataResponse { return $this->run(function () use ($id) { $this->service->deleteDepartment($id); return ['ok' => true]; }); }
    #[NoAdminRequired]
    public function week(): DataResponse { return $this->run(function () { $this->service->saveWeek($this->request->getParams()); return ['ok' => true]; }); }
    #[NoAdminRequired]
    public function statistics(): DataResponse { return $this->run(fn() => $this->service->statistics()); }
    #[NoAdminRequired]
    public function resend(int $id): DataResponse { return $this->run(fn() => ['mailSent' => $this->service->resend($id)]); }
    #[NoAdminRequired]
    public function resendCancellation(int $id): DataResponse { return $this->run(fn() => ['mailSent' => $this->service->resendCancellation($id)]); }
}
