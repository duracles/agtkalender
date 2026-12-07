<?php
declare(strict_types=1);

namespace OCA\AgtKalender\Service;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserSession;
use OCP\Mail\IMailer;
use Psr\Log\LoggerInterface;
use OCP\DB\Types;
use RuntimeException;
use Throwable;

class BookingService {
    private const APP = 'agtkalender';
    private DateTimeZone $zone;

    public function __construct(
        private IDBConnection $db,
        private IConfig $config,
        private IGroupManager $groups,
        private IUserSession $session,
        private IMailer $mailer,
        private LoggerInterface $logger,
    ) {
        $this->zone = new DateTimeZone('Europe/Berlin');
    }

    private function user() {
        $user = $this->session->getUser();
        if ($user === null) { throw new RuntimeException('Bitte melde dich bei Nextcloud an.'); }
        return $user;
    }

    public function isAdmin(): bool {
        $id = $this->user()->getUID();
        $group = $this->config->getAppValue(self::APP, 'admin_group', 'agt-admins');
        return $group !== '' && $this->groups->isInGroup($id, $group);
    }

    public function requireAdmin(): void {
        if (!$this->isAdmin()) { throw new RuntimeException('Keine Administratorberechtigung.'); }
    }

    public function departments(): array {
        $q = $this->db->getQueryBuilder();
        $rows = $q->select('id', 'name', 'group_id')->from('agt_departments')->orderBy('name')->executeQuery()->fetchAllAssociative();
        return array_map(static fn($r) => ['id' => (int)$r['id'], 'name' => $r['name'], 'groupId' => $r['group_id']], $rows);
    }

    public function searchGroups(string $query): array {
        $this->requireAdmin();
        $query = trim($query);
        if (mb_strlen($query) > 100) { throw new InvalidArgumentException('Suchbegriff ist zu lang.'); }
        $groups = $this->groups->search($query, 50, 0);
        return array_map(static fn($group) => [
            'id' => $group->getGID(),
            'name' => $group->getDisplayName(),
        ], $groups);
    }

    private function allowedDepartments(): array {
        if ($this->isAdmin()) { return $this->departments(); }
        $uid = $this->user()->getUID();
        return array_values(array_filter($this->departments(), fn($d) => $this->groups->isInGroup($uid, $d['groupId'])));
    }

    public function requireReader(): void {
        if (!$this->isAdmin() && $this->allowedDepartments() === []) {
            throw new RuntimeException('Du bist keiner buchungsberechtigten Feuerwehrgruppe zugeordnet.');
        }
    }

    private function setting(string $key, string $default = ''): string {
        return $this->config->getAppValue(self::APP, $key, $default);
    }

    private function capacity(): int { return (int)$this->setting('default_capacity', '20'); }

    private function visibleWeeks(): int { return (int)$this->setting('visible_weeks', '26'); }

    private function selectWeek(string $key): ?array {
        $q = $this->db->getQueryBuilder();
        $row = $q->select('*')->from('agt_weeks')->where($q->expr()->eq('week_key', $q->createNamedParameter($key)))->executeQuery()->fetchAssociative();
        return $row ?: null;
    }

    private function ensureWeek(string $key): array {
        $row = $this->selectWeek($key);
        if ($row !== null) { return $row; }
        try {
            $q = $this->db->getQueryBuilder();
            $q->insert('agt_weeks')->values([
                'week_key' => $q->createNamedParameter($key),
                'capacity' => $q->createNamedParameter($this->capacity()),
                'reserved' => $q->createNamedParameter(0),
                'blocked' => $q->createNamedParameter(0, Types::INTEGER),
            ])->executeStatement();
        } catch (Throwable $e) {
            // A simultaneous request may have inserted this week already.
            if ($this->selectWeek($key) === null) { throw $e; }
        }
        return $this->selectWeek($key);
    }

    private function weekKeys(DateTimeImmutable $start, DateTimeImmutable $end): array {
        $last = $end->modify('-1 second');
        $at = $start->setTime(0, 0)->modify('monday this week');
        $keys = [];
        while ($at <= $last) {
            $keys[] = $at->format('o-\WW');
            $at = $at->add(new DateInterval('P1W'));
        }
        return $keys;
    }

    private function localTime(string $value): DateTimeImmutable {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/D', $value)) {
            throw new InvalidArgumentException('Datum und Uhrzeit sind erforderlich.');
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, $this->zone);
        if ($date === false || $date->format('Y-m-d\TH:i') !== $value) {
            throw new InvalidArgumentException('Ungültiges Datum oder Uhrzeit.');
        }
        return $date;
    }

    public function overview(): array {
        $this->user();
        $admin = $this->isAdmin();
        $allowedDepartments = $this->allowedDepartments();
        $canBook = $admin || $allowedDepartments !== [];
        $now = new DateTimeImmutable('now', $this->zone);
        $weeks = [];
        $monday = $now->modify('monday this week')->setTime(0, 0);
        for ($i = 0; $i < $this->visibleWeeks(); $i++) {
            $date = $monday->add(new DateInterval('P' . $i . 'W'));
            $key = $date->format('o-\WW');
            $row = $this->selectWeek($key);
            $weeks[] = ['key' => $key, 'capacity' => $row ? (int)$row['capacity'] : $this->capacity(),
                'reserved' => $row ? (int)$row['reserved'] : 0, 'blocked' => $row ? filter_var($row['blocked'], FILTER_VALIDATE_BOOLEAN) : false];
        }
        $rows = [];
        if ($canBook) {
            $q = $this->db->getQueryBuilder();
            $q->select('*')->from('agt_bookings')->where($q->expr()->gte('pickup_at', $q->createNamedParameter($now->modify('-8 weeks')->getTimestamp())));
            if (!$admin) { $q->andWhere($q->expr()->eq('user_id', $q->createNamedParameter($this->user()->getUID()))); }
            $rows = $q->orderBy('pickup_at', 'ASC')->executeQuery()->fetchAllAssociative();
        }
        return [
            'admin' => $admin, 'canBook' => $canBook, 'departments' => $allowedDepartments, 'weeks' => $weeks,
            'bookings' => array_map([$this, 'bookingOutput'], $rows),
            'settings' => $admin ? ['defaultCapacity' => $this->capacity(), 'visibleWeeks' => $this->visibleWeeks(), 'notificationEmail' => $this->setting('notification_email'), 'adminGroup' => $this->setting('admin_group', 'agt-admins')] : null,
        ];
    }

    private function bookingOutput(array $r): array {
        return ['id' => (int)$r['id'], 'department' => $r['department_name'], 'userId' => $r['user_id'],
            'quantity' => (int)$r['quantity'], 'pickupAt' => (int)$r['pickup_at'], 'returnAt' => (int)$r['return_at'],
            'contact' => $r['contact'], 'phone' => $r['phone'], 'type' => $r['booking_type'],
            'remarks' => $r['remarks'] ?? '', 'weeks' => json_decode($r['week_keys'], true) ?: [],
            'status' => $r['status'], 'mailStatus' => $r['mail_status'],
            'cancelReason' => $r['cancel_reason'] ?? '', 'cancelledBy' => $r['cancelled_by'] ?? '',
            'cancelMailStatus' => $r['cancel_mail_status'] ?? null];
    }

    public function book(array $input): array {
        $this->requireReader();
        $departmentId = (int)($input['departmentId'] ?? 0);
        $department = null;
        foreach ($this->allowedDepartments() as $d) {
            if ($d['id'] === $departmentId) { $department = $d; break; }
        }
        if ($department === null) { throw new InvalidArgumentException('Feuerwehr nicht buchbar.'); }
        $quantity = filter_var($input['quantity'] ?? null, FILTER_VALIDATE_INT);
        if ($quantity === false || $quantity < 1 || $quantity > 10000) { throw new InvalidArgumentException('Gerätezahl muss zwischen 1 und 10000 liegen.'); }
        $start = $this->localTime((string)($input['pickupAt'] ?? ''));
        $end = $this->localTime((string)($input['returnAt'] ?? ''));
        if ($start->getTimestamp() < time() - 60 || $end <= $start || $end > $start->add(new DateInterval('P28D'))) {
            throw new InvalidArgumentException('Abholung muss in der Zukunft liegen; Rückgabe danach und innerhalb von 28 Tagen.');
        }
        $keys = $this->weekKeys($start, $end);
        $type = (string)($input['type'] ?? '');
        if (!in_array($type, ['exchange', 'training', 'other'], true)) { throw new InvalidArgumentException('Bitte eine Buchungsart wählen.'); }
        $contact = trim((string)($input['contact'] ?? ''));
        $phone = trim((string)($input['phone'] ?? ''));
        $remarks = trim((string)($input['remarks'] ?? ''));
        if ($contact === '' || mb_strlen($contact) > 150 || !preg_match('/^[0-9+()\-\/ .]{5,60}$/D', $phone) || mb_strlen($remarks) > 2000) {
            throw new InvalidArgumentException('Bitte Ansprechpartner, Telefonnummer und Bemerkung prüfen.');
        }
        $email = trim((string)$this->user()->getEMailAddress());
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { throw new InvalidArgumentException('Deinem Nextcloud-Konto fehlt eine gültige E-Mail-Adresse.'); }
        if (!filter_var($this->setting('notification_email'), FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Die Benachrichtigungsadresse muss zuerst in den Einstellungen hinterlegt werden.');
        }
        foreach ($keys as $key) { $this->ensureWeek($key); }
        $this->db->beginTransaction();
        try {
            foreach ($keys as $key) {
                $updated = $this->db->executeStatement(
                    'UPDATE *PREFIX*agt_weeks SET reserved = reserved + ? WHERE week_key = ? AND blocked = 0 AND reserved + ? <= capacity',
                    [$quantity, $key, $quantity],
                    [Types::INTEGER, Types::STRING, Types::INTEGER],
                );
                if ($updated !== 1) { throw new InvalidArgumentException("KW $key ist gesperrt oder hat zu wenig freie Geräte."); }
            }
            $q = $this->db->getQueryBuilder();
            $q->insert('agt_bookings')->values([
                'department_id' => $q->createNamedParameter($departmentId),
                'department_name' => $q->createNamedParameter($department['name']),
                'user_id' => $q->createNamedParameter($this->user()->getUID()),
                'user_email' => $q->createNamedParameter($email),
                'quantity' => $q->createNamedParameter($quantity),
                'pickup_at' => $q->createNamedParameter($start->getTimestamp()),
                'return_at' => $q->createNamedParameter($end->getTimestamp()),
                'contact' => $q->createNamedParameter($contact),
                'phone' => $q->createNamedParameter($phone),
                'booking_type' => $q->createNamedParameter($type),
                'remarks' => $q->createNamedParameter($remarks),
                'week_keys' => $q->createNamedParameter(json_encode($keys)),
                'status' => $q->createNamedParameter('active'),
                'mail_status' => $q->createNamedParameter('pending'),
                'created_at' => $q->createNamedParameter(time()),
            ])->executeStatement();
            $id = $this->db->lastInsertId('agt_bookings');
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        try {
            $mailed = $this->sendConfirmation($id);
        } catch (Throwable $e) {
            // The booking has already committed. A mail/status error must not
            // tell the user to repeat the booking and reserve devices twice.
            $this->logger->error('AGT-Buchung ' . $id . ': Bestätigung konnte nicht abgeschlossen werden', ['app' => self::APP, 'exception' => $e]);
            $mailed = false;
        }
        return ['id' => $id, 'mailSent' => $mailed];
    }

    private function bookingById(int $id): array {
        $q = $this->db->getQueryBuilder();
        $row = $q->select('*')->from('agt_bookings')->where($q->expr()->eq('id', $q->createNamedParameter($id)))->executeQuery()->fetchAssociative();
        if (!$row) { throw new InvalidArgumentException('Buchung nicht gefunden.'); }
        return $row;
    }

    public function changeQuantity(int $id, string $requestedQuantity): array {
        $this->requireReader();
        $quantity = filter_var($requestedQuantity, FILTER_VALIDATE_INT);
        if ($quantity === false || $quantity < 1 || $quantity > 10000) {
            throw new InvalidArgumentException('Gerätezahl muss zwischen 1 und 10000 liegen.');
        }
        $r = $this->bookingById($id);
        if (!$this->isAdmin() && $r['user_id'] !== $this->user()->getUID()) {
            throw new RuntimeException('Diese Buchung darfst du nicht ändern.');
        }
        if ($r['status'] !== 'active') { throw new InvalidArgumentException('Stornierte Buchungen können nicht geändert werden.'); }
        $oldQuantity = (int)$r['quantity'];
        if ($quantity === $oldQuantity) { throw new InvalidArgumentException('Die neue Gerätezahl entspricht der bisherigen.'); }
        $difference = abs($quantity - $oldQuantity);
        $this->db->beginTransaction();
        try {
            $q = $this->db->getQueryBuilder();
            $q->update('agt_bookings')->set('quantity', $q->createNamedParameter($quantity, Types::INTEGER))
                ->where($q->expr()->eq('id', $q->createNamedParameter($id)))
                ->andWhere($q->expr()->eq('status', $q->createNamedParameter('active')))
                ->andWhere($q->expr()->eq('quantity', $q->createNamedParameter($oldQuantity, Types::INTEGER)));
            if ($q->executeStatement() !== 1) {
                throw new InvalidArgumentException('Die Buchung wurde zwischenzeitlich geändert oder storniert. Bitte neu laden.');
            }
            foreach (json_decode($r['week_keys'], true) ?: [] as $key) {
                if ($quantity > $oldQuantity) {
                    $updated = $this->db->executeStatement(
                        'UPDATE *PREFIX*agt_weeks SET reserved = reserved + ? WHERE week_key = ? AND blocked = 0 AND reserved + ? <= capacity',
                        [$difference, $key, $difference],
                        [Types::INTEGER, Types::STRING, Types::INTEGER],
                    );
                    if ($updated !== 1) { throw new InvalidArgumentException("KW $key ist gesperrt oder hat zu wenig freie Geräte."); }
                } else {
                    $updated = $this->db->executeStatement(
                        'UPDATE *PREFIX*agt_weeks SET reserved = reserved - ? WHERE week_key = ? AND reserved >= ?',
                        [$difference, $key, $difference],
                        [Types::INTEGER, Types::STRING, Types::INTEGER],
                    );
                    if ($updated !== 1) { throw new RuntimeException("Das Kontingent für KW $key konnte nicht angepasst werden."); }
                }
            }
            $this->db->commit();
        } catch (Throwable $e) { $this->db->rollBack(); throw $e; }
        try {
            $mailed = $this->sendQuantityChange($r, $oldQuantity, $quantity);
        } catch (Throwable $e) {
            $this->logger->error('AGT-Buchung ' . $id . ': Änderungs-Mail konnte nicht abgeschlossen werden', ['app' => self::APP, 'exception' => $e]);
            $mailed = false;
        }
        return ['oldQuantity' => $oldQuantity, 'newQuantity' => $quantity, 'mailSent' => $mailed];
    }

    private function sendQuantityChange(array $r, int $oldQuantity, int $newQuantity): bool {
        $id = (int)$r['id'];
        $format = fn($ts) => (new DateTimeImmutable('@' . $ts))->setTimezone($this->zone)->format('d.m.Y H:i');
        $body = "AGT-Buchung #$id: Gerätezahl geändert\n\nFeuerwehr: {$r['department_name']}\n"
            . "Bisherige Gerätezahl: $oldQuantity\nNeue Gerätezahl: $newQuantity\n"
            . "Abholung: " . $format($r['pickup_at']) . " Uhr\nRückgabe: " . $format($r['return_at'])
            . " Uhr\nAnsprechpartner: {$r['contact']}\nTelefon: {$r['phone']}\n"
            . "Geändert von: " . $this->user()->getUID() . "\n";
        $sent = true;
        foreach (array_unique([$r['user_email'], $this->setting('notification_email')]) as $address) {
            try {
                if (!filter_var($address, FILTER_VALIDATE_EMAIL)) { throw new RuntimeException('Empfängeradresse fehlt.'); }
                $message = $this->mailer->createMessage();
                $message->setTo([$address]);
                $message->setSubject('Änderung AGT-Buchung #' . $id . ' – ' . $r['department_name']);
                $message->setPlainBody($body);
                $this->mailer->send($message);
            } catch (Throwable $e) {
                $this->logger->error('AGT-Buchung ' . $id . ': Änderungs-Mail fehlgeschlagen', ['app' => self::APP, 'exception' => $e]);
                $sent = false;
            }
        }
        return $sent;
    }

    public function cancel(int $id, string $reason): array {
        $this->requireReader();
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 2000) {
            throw new InvalidArgumentException('Bitte einen Stornogrund mit höchstens 2000 Zeichen angeben.');
        }
        $r = $this->bookingById($id);
        if (!$this->isAdmin() && $r['user_id'] !== $this->user()->getUID()) {
            throw new RuntimeException('Diese Buchung darfst du nicht stornieren.');
        }
        $this->db->beginTransaction();
        try {
            $q = $this->db->getQueryBuilder();
            $q->update('agt_bookings')->set('status', $q->createNamedParameter('cancelled'))
                ->set('cancelled_at', $q->createNamedParameter(time()))
                ->set('cancel_reason', $q->createNamedParameter($reason))
                ->set('cancelled_by', $q->createNamedParameter($this->user()->getUID()))
                ->set('cancel_mail_status', $q->createNamedParameter('pending'))
                ->where($q->expr()->eq('id', $q->createNamedParameter($id)))
                ->andWhere($q->expr()->eq('status', $q->createNamedParameter('active')))
                ->andWhere($q->expr()->eq('quantity', $q->createNamedParameter((int)$r['quantity'], Types::INTEGER)));
            if ($q->executeStatement() !== 1) { throw new InvalidArgumentException('Die Buchung wurde zwischenzeitlich geändert oder bereits storniert. Bitte neu laden.'); }
            foreach (json_decode($r['week_keys'], true) ?: [] as $key) {
                $quantity = (int)$r['quantity'];
                $updated = $this->db->executeStatement(
                    'UPDATE *PREFIX*agt_weeks SET reserved = reserved - ? WHERE week_key = ? AND reserved >= ?',
                    [$quantity, $key, $quantity],
                    [Types::INTEGER, Types::STRING, Types::INTEGER],
                );
                if ($updated !== 1) { throw new RuntimeException('Wochenkontingent konnte nicht freigegeben werden.'); }
            }
            $this->db->commit();
        } catch (Throwable $e) { $this->db->rollBack(); throw $e; }
        try {
            $mailed = $this->sendCancellation($id);
        } catch (Throwable $e) {
            $this->logger->error('AGT-Buchung ' . $id . ': Storno-Mail konnte nicht abgeschlossen werden', ['app' => self::APP, 'exception' => $e]);
            $mailed = false;
        }
        return ['mailSent' => $mailed];
    }

    public function settings(array $input): void {
        $this->requireAdmin();
        $capacity = filter_var($input['defaultCapacity'] ?? null, FILTER_VALIDATE_INT);
        $visibleWeeks = filter_var($input['visibleWeeks'] ?? null, FILTER_VALIDATE_INT);
        $email = trim((string)($input['notificationEmail'] ?? ''));
        $group = trim((string)($input['adminGroup'] ?? ''));
        if ($capacity === false || $capacity < 1 || $capacity > 10000 || $visibleWeeks === false || $visibleWeeks < 1 || $visibleWeeks > 104 || !filter_var($email, FILTER_VALIDATE_EMAIL) || $group === '' || $this->groups->get($group) === null) {
            throw new InvalidArgumentException('Kapazität, Anzahl angezeigter Wochen (1 bis 104), E-Mail-Adresse oder vorhandene Admin-Gruppe ungültig.');
        }
        $this->config->setAppValue(self::APP, 'default_capacity', (string)$capacity);
        $this->config->setAppValue(self::APP, 'visible_weeks', (string)$visibleWeeks);
        $this->config->setAppValue(self::APP, 'notification_email', $email);
        $this->config->setAppValue(self::APP, 'admin_group', $group);
    }

    public function saveDepartment(array $input): void {
        $this->requireAdmin();
        $name = trim((string)($input['name'] ?? ''));
        $group = trim((string)($input['groupId'] ?? ''));
        if ($name === '' || mb_strlen($name) > 150 || $group === '' || $this->groups->get($group) === null) {
            throw new InvalidArgumentException('Name und vorhandene Nextcloud-Gruppe angeben.');
        }
        $q = $this->db->getQueryBuilder();
        $q->insert('agt_departments')->values(['name' => $q->createNamedParameter($name), 'group_id' => $q->createNamedParameter($group)])->executeStatement();
    }

    public function deleteDepartment(int $id): void {
        $this->requireAdmin();
        $q = $this->db->getQueryBuilder();
        $q->delete('agt_departments')->where($q->expr()->eq('id', $q->createNamedParameter($id)))->executeStatement();
        // Historic bookings keep their department name for reports.
    }

    public function saveWeek(array $input): void {
        $this->requireAdmin();
        $key = (string)($input['key'] ?? '');
        if (!preg_match('/^\d{4}-W(0[1-9]|[1-4][0-9]|5[0-3])$/D', $key)) { throw new InvalidArgumentException('Kalenderwoche ungültig.'); }
        $year = (int)substr($key, 0, 4);
        $week = (int)substr($key, 6);
        if ((new DateTimeImmutable('now', $this->zone))->setISODate($year, $week)->format('o-\WW') !== $key) {
            throw new InvalidArgumentException('Diese ISO-Kalenderwoche existiert nicht.');
        }
        $capacity = filter_var($input['capacity'] ?? null, FILTER_VALIDATE_INT);
        if ($capacity === false || $capacity < 0 || $capacity > 10000) { throw new InvalidArgumentException('Kapazität muss zwischen 0 und 10000 liegen.'); }
        $blocked = filter_var($input['blocked'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        $this->ensureWeek($key);
        $q = $this->db->getQueryBuilder();
        $q->update('agt_weeks')->set('capacity', $q->createNamedParameter($capacity))
            ->set('blocked', $q->createNamedParameter($blocked, Types::INTEGER))
            ->where($q->expr()->eq('week_key', $q->createNamedParameter($key)))
            ->andWhere($q->expr()->lte('reserved', $q->createNamedParameter($capacity)));
        if ($q->executeStatement() !== 1) {
            // MySQL can report zero affected rows when the saved values were unchanged.
            $row = $this->selectWeek($key);
            if ($row === null || (int)$row['reserved'] > $capacity) {
                throw new InvalidArgumentException('Die Kapazität liegt unter bereits gebuchten Geräten.');
            }
        }
    }

    public function statistics(): array {
        $this->requireAdmin();
        $q = $this->db->getQueryBuilder();
        $weeks = $q->select('*')->from('agt_weeks')->orderBy('week_key', 'DESC')->setMaxResults(104)->executeQuery()->fetchAllAssociative();
        $weekOutput = [];
        foreach ($weeks as $r) {
            $weekOutput[$r['week_key']] = ['key' => $r['week_key'], 'capacity' => (int)$r['capacity'],
                'reserved' => (int)$r['reserved'], 'blocked' => filter_var($r['blocked'], FILTER_VALIDATE_BOOLEAN)];
        }
        foreach ($this->overview()['weeks'] as $week) { $weekOutput[$week['key']] ??= $week; }
        ksort($weekOutput);
        $chartWeeks = [];
        $monday = (new DateTimeImmutable('now', $this->zone))->modify('monday this week')->setTime(0, 0);
        for ($offset = -8; $offset < 20; $offset++) {
            $key = $monday->modify($offset . ' weeks')->format('o-\WW');
            $chartWeeks[] = $weekOutput[$key] ?? ['key' => $key, 'capacity' => $this->capacity(), 'reserved' => 0, 'blocked' => false];
        }
        $q = $this->db->getQueryBuilder();
        $rows = $q->select('department_name', 'booking_type', 'quantity', 'status')->from('agt_bookings')->executeQuery()->fetchAllAssociative();
        $byDepartment = []; $byType = []; $total = 0; $cancelled = 0;
        foreach ($rows as $r) {
            if ($r['status'] !== 'active') { $cancelled++; continue; }
            $total++;
            $name = $r['department_name']; $type = $r['booking_type'];
            $byDepartment[$name] = ($byDepartment[$name] ?? 0) + 1;
            $byType[$type] = ($byType[$type] ?? 0) + 1;
        }
        arsort($byDepartment);
        return ['total' => $total, 'cancelled' => $cancelled, 'byDepartment' => $byDepartment, 'byType' => $byType,
            'weeks' => array_values($weekOutput), 'chartWeeks' => $chartWeeks];
    }

    public function resend(int $id): bool {
        $this->requireAdmin();
        return $this->sendConfirmation($id);
    }

    public function resendCancellation(int $id): bool {
        $this->requireAdmin();
        return $this->sendCancellation($id);
    }

    private function sendCancellation(int $id): bool {
        $r = $this->bookingById($id);
        if ($r['status'] !== 'cancelled' || trim((string)($r['cancel_reason'] ?? '')) === '') {
            throw new InvalidArgumentException('Für diese Buchung liegt keine Stornierung mit Grund vor.');
        }
        $format = fn($ts) => (new DateTimeImmutable('@' . $ts))->setTimezone($this->zone)->format('d.m.Y H:i');
        $body = "AGT-Buchung #$id storniert\n\nFeuerwehr: {$r['department_name']}\nGeräte: {$r['quantity']}\nAbholung: " . $format($r['pickup_at'])
            . " Uhr\nRückgabe: " . $format($r['return_at']) . " Uhr\nAnsprechpartner: {$r['contact']}\nTelefon: {$r['phone']}\n"
            . "Storniert am: " . $format($r['cancelled_at']) . " Uhr\nStorniert von: {$r['cancelled_by']}\nStornogrund: {$r['cancel_reason']}\n";
        $sent = true;
        foreach (array_unique([$r['user_email'], $this->setting('notification_email')]) as $address) {
            try {
                if (!filter_var($address, FILTER_VALIDATE_EMAIL)) { throw new RuntimeException('Empfängeradresse fehlt.'); }
                $message = $this->mailer->createMessage();
                $message->setTo([$address]);
                $message->setSubject('Stornierung AGT-Buchung #' . $id . ' – ' . $r['department_name']);
                $message->setPlainBody($body);
                $this->mailer->send($message);
            } catch (Throwable $e) {
                $this->logger->error('AGT-Buchung ' . $id . ': Storno-Mail fehlgeschlagen', ['app' => self::APP, 'exception' => $e]);
                $sent = false;
            }
        }
        $q = $this->db->getQueryBuilder();
        $q->update('agt_bookings')->set('cancel_mail_status', $q->createNamedParameter($sent ? 'sent' : 'failed'))
            ->where($q->expr()->eq('id', $q->createNamedParameter($id)))->executeStatement();
        return $sent;
    }

    private function sendConfirmation(int $id): bool {
        $r = $this->bookingById($id);
        if ($r['status'] !== 'active') { throw new InvalidArgumentException('Stornierte Buchung kann nicht bestätigt werden.'); }
        $label = match ($r['booking_type']) {
            'exchange' => 'Eigene Geräte, später Tauschgeräte',
            'training' => 'Zusätzliche Ausbildungsgeräte, anschließend Rückgabe',
            'other' => 'Sonstiges',
            default => 'Unbekannte Buchungsart',
        };
        $format = fn($ts) => (new DateTimeImmutable('@' . $ts))->setTimezone($this->zone)->format('d.m.Y H:i');
        $body = "AGT-Buchung #$id bestätigt\n\nFeuerwehr: {$r['department_name']}\nGeräte: {$r['quantity']}\nArt: $label\nAbholung: " . $format($r['pickup_at'])
            . " Uhr\nRückgabe: " . $format($r['return_at']) . " Uhr\nAnsprechpartner: {$r['contact']}\nTelefon: {$r['phone']}\nBemerkung: "
            . ($r['remarks'] ?: '–') . "\nBuchende Person: {$r['user_id']}\n";
        try {
            $recipients = array_values(array_unique([$r['user_email'], $this->setting('notification_email')]));
            foreach ($recipients as $address) {
                if (!filter_var($address, FILTER_VALIDATE_EMAIL)) { throw new RuntimeException('Empfängeradresse fehlt.'); }
                $message = $this->mailer->createMessage();
                $message->setTo([$address]);
                $message->setSubject('AGT-Buchung #' . $id . ' – ' . $r['department_name']);
                $message->setPlainBody($body);
                $this->mailer->send($message);
            }
            $status = 'sent';
        } catch (Throwable $e) {
            $this->logger->error('AGT-Buchung ' . $id . ': E-Mail-Versand fehlgeschlagen', ['app' => self::APP, 'exception' => $e]);
            $status = 'failed';
        }
        $q = $this->db->getQueryBuilder();
        $q->update('agt_bookings')->set('mail_status', $q->createNamedParameter($status))
            ->where($q->expr()->eq('id', $q->createNamedParameter($id)))->executeStatement();
        return $status === 'sent';
    }
}
