<?php

declare(strict_types=1);
/*
 * @addtogroup siro
 * @{
 *
 * @package       SIRO Splitter
 * @file          module.php
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2020-2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 * @version       1.50
 */
require_once __DIR__ . '/../libs/SIROClass.php';  // diverse Klassen

eval('declare(strict_types=1);namespace SIROSplitter {?>' . file_get_contents(__DIR__ . '/../libs/helper/BufferHelper.php') . '}');
eval('declare(strict_types=1);namespace SIROSplitter {?>' . file_get_contents(__DIR__ . '/../libs/helper/ParentIOHelper.php') . '}');
eval('declare(strict_types=1);namespace SIROSplitter {?>' . file_get_contents(__DIR__ . '/../libs/helper/SemaphoreHelper.php') . '}');

/**
 * SIROSplitter setzt das Protokoll der SIRO Bridge (RS485) um und verteilt die Daten an die Geräte-Instanzen.
 *
 * Der Bus ist halbduplex: Es läuft immer nur eine Anfrage (Senden und Warten auf die Antwort), weitere Anfragen
 * warten auf den Bus. Zwischen zwei Befehlen liegt die eingestellte Pause (Herstellerdoku: mehr als 100 ms).
 *
 * @property string $ReceiveBuffer Noch nicht verarbeitete Daten des Datenstroms.
 * @property array $ReplyDeviceFrames Offene Anfragen an Geräte, Schlüssel ist die Geräteadresse, Wert ['Command' => string, 'Response' => ?\SIRO\DeviceFrame].
 * @property string $BridgeAddress Adresse der Bridge, 000 solange sie unbekannt ist.
 * @property ?\SIRO\BridgeFrame $ResponseFrame Antwort der Bridge auf die offene Anfrage.
 * @property string $PendingBridgeCommand Kommando der offenen Anfrage an die Bridge, leer wenn keine offen ist.
 * @property float $LastSend Zeitpunkt des letzten gesendeten Befehls (microtime).
 * @property ?array $SearchResult Geräte der laufenden Gerätesuche, je Eintrag ['Address' => string, 'Type' => string]; null wenn keine läuft.
 * @property bool $SearchFinished true wenn die Bridge das Ende der Geräteliste gemeldet hat.
 * @property int $ParentID Aktueller IO-Parent.
 *
 * @method bool lock(string $ident)
 * @method void unlock(string $ident)
 * @method int RegisterParent()
 * @method void IOMessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data)
 * @method bool IORequestAction(string $Ident, mixed $Value)
 */
class SIROSplitter extends IPSModuleStrict
{
    use \SIRO\DebugHelper;
    use \SIROSplitter\Semaphore;
    use \SIROSplitter\BufferHelper;
    use \SIROSplitter\InstanceStatus {
        \SIROSplitter\InstanceStatus::MessageSink as IOMessageSink;
        \SIROSplitter\InstanceStatus::RequestAction as IORequestAction;
    }

    /** Darstellung der Firmware als Text. */
    private const FirmwarePresentation = [
        'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
        'ICON'         => 'microchip'
    ];

    /** Status: Die Bridge antwortet beim Verbinden nicht. */
    private const StatusBridgeNotFound = IS_EBASE + 1;

    /** Status: Die Bridge antwortet im Betrieb nicht mehr. */
    private const StatusConnectionLost = IS_EBASE + 2;

    /** Maximale Größe des unvollständigen Restes im Empfangsbuffer. */
    private const MaxReceiveBuffer = 512;

    /**
     * Interne Funktion des SDK.
     */
    public function Create(): void
    {
        parent::Create();
        // 000 = Bridge suchen. Bei mehreren Bridges an einem Bus antworten sonst alle gleichzeitig.
        $this->RegisterPropertyString(\SIRO\Property::BridgeAddress, \SIRO\Protocol::BroadcastAddress);
        $this->RegisterPropertyInteger(\SIRO\Property::SendInterval, 100);
        $this->RegisterPropertyInteger(\SIRO\Property::KeepAliveInterval, 300);
        $this->RegisterTimer(\SIRO\Timer::KeepAlive, 0, 'IPS_RequestAction(' . $this->InstanceID . ',"' . \SIRO\Action::KeepAlive . '",true);');
        $this->ParentID = 0;
        $this->InitBuffers();
    }

    /**
     * Interne Funktion des SDK.
     */
    public function ApplyChanges(): void
    {
        parent::ApplyChanges();
        $this->SetTimerInterval(\SIRO\Timer::KeepAlive, 0);
        $this->InitBuffers();
        $this->SetSummary(\SIRO\Protocol::BroadcastAddress);
        $this->RegisterMessage(0, IPS_KERNELSTARTED);
        $this->RegisterMessage($this->InstanceID, FM_CONNECT);
        $this->RegisterMessage($this->InstanceID, FM_DISCONNECT);

        $this->RegisterVariableString(\SIRO\Variables::Firmware, $this->Translate('Firmware'), self::FirmwarePresentation, 0);
        // Fremde Instanzen (IO) dürfen erst gelesen werden, wenn der Kernel bereit ist.
        if (IPS_GetKernelRunlevel() != KR_READY) {
            $this->SetStatus(IS_INACTIVE);
            return;
        }
        $this->RegisterParent();
        $this->IOChangeState($this->HasActiveParent() ? IS_ACTIVE : IS_INACTIVE);
    }

    /**
     * Interne Funktion des SDK.
     * Beschreibt die möglichen IO-Instanzen: Serieller Port (Standard) oder Client Socket für LAN/RS485 Wandler.
     */
    public function GetCompatibleParents(): string
    {
        return json_encode([
            'type'      => 'require',
            'moduleIDs' => [
                \SIRO\GUID::SerialPort,
                \SIRO\GUID::ClientSocket
            ]
        ]);
    }

    /**
     * Interne Funktion des SDK.
     * Verarbeitet den Start des Kernels und die Meldungen des IO-Parent.
     */
    public function MessageSink(int $TimeStamp, int $SenderID, int $Message, array $Data): void
    {
        if ($Message == IPS_KERNELSTARTED) {
            $this->RegisterParent();
            $this->IOChangeState($this->HasActiveParent() ? IS_ACTIVE : IS_INACTIVE);
            return;
        }
        // Vor dem Start des Kernels sind die Instanzen der Parents noch nicht nutzbar.
        if (IPS_GetKernelRunlevel() != KR_READY) {
            return;
        }
        $this->IOMessageSink($TimeStamp, $SenderID, $Message, $Data);
    }

    /**
     * Interne Funktion des SDK.
     * Nimmt entkoppelte Aufrufe entgegen: Statusänderungen des IO-Parent, Verbindungsprüfung und Erstabruf der Geräte.
     */
    public function RequestAction(string $Ident, mixed $Value): void
    {
        switch ($Ident) {
            case \SIRO\Action::KeepAlive:
                $this->KeepAlive();
                return;
            case \SIRO\Action::RefreshDevices:
                $this->RefreshDevices();
                return;
        }
        $this->IORequestAction($Ident, $Value);
    }

    /**
     * Interne Funktion des SDK.
     * Gibt die Schnittstellenparameter für einen seriellen Port vor.
     */
    public function GetConfigurationForParent(): string
    {
        $ParentID = IPS_GetInstance($this->InstanceID)['ConnectionID'];
        if (($ParentID > 0) && IPS_InstanceExists($ParentID)) {
            if (IPS_GetInstance($ParentID)['ModuleInfo']['ModuleID'] == \SIRO\GUID::SerialPort) {
                return json_encode([
                    'BaudRate' => '9600',
                    'DataBits' => '8',
                    'StopBits' => '1',
                    'Parity'   => 'None'
                ]);
            }
        }
        // Client Socket usw.: Die Schnittstelle stellt der Nutzer am Wandler ein.
        return '{}';
    }

    /**
     * Startet die Bridge neu. Danach wird die Verbindung geprüft und die Statusmeldungen werden wieder eingeschaltet.
     *
     * @return bool true wenn die Bridge den Neustart bestätigt hat.
     */
    public function RebootBridge(): bool
    {
        if ($this->GetStatus() != IS_ACTIVE) {
            echo $this->Translate('Bridge is not connected.') . PHP_EOL;
            return false;
        }
        if ($this->SendBridgeRequest(\SIRO\BridgeCommand::Reboot, '') === null) {
            return false;
        }
        // Die Bridge braucht Zeit zum Starten; die Prüfung stellt danach wieder den eingestellten Abstand ein.
        $this->SetTimerInterval(\SIRO\Timer::KeepAlive, \SIRO\Protocol::RebootCheckDelay * 1000);
        return true;
    }

    /**
     * Interne Funktion des SDK.
     * Sendet die Anfrage einer Geräte-Instanz an die Bridge und liefert die Antwort des Gerätes.
     *
     * @return string Ergebnis als JSON, siehe \SIRO\SendResult.
     */
    public function ForwardData(string $JSONString): string
    {
        $Request = \SIRO\DeviceFrame::FromArray(json_decode($JSONString, true));
        if ($Request === null) {
            $this->SendDebug('Invalid request', $JSONString, 0);
            return \SIRO\SendResult::Encode(null, \SIRO\SendError::Invalid);
        }
        if (($Request->Command == \SIRO\DeviceCommand::Version) && ($Request->Address == \SIRO\Protocol::BroadcastAddress)) {
            // Gerätesuche des Konfigurators: Der Splitter sammelt die Liste und hält dabei den Bus belegt.
            if ($this->GetStatus() != IS_ACTIVE) {
                return \SIRO\SendResult::Encode(null, \SIRO\SendError::NotConnected);
            }
            $Devices = $this->SearchDevices();
            return \SIRO\SendResult::Encode(null, ($Devices === null) ? \SIRO\SendError::Timeout : '', $this->BridgeAddress, $Devices);
        }
        [$Error, $Response] = $this->DeviceRequest($Request);
        return \SIRO\SendResult::Encode($Response, $Error, $this->BridgeAddress);
    }

    /**
     * Interne Funktion des SDK.
     * Zerlegt den Datenstrom der Bridge und verteilt die Pakete.
     */
    public function ReceiveData(string $JSONString): string
    {
        $Data = hex2bin((string) (json_decode($JSONString, true)['Buffer'] ?? ''));
        if ($Data === false) {
            return '';
        }
        $this->SendDebug('Receive Data', $Data, 0);
        [$Packets, $Tail] = \SIRO\StreamParser::Split($this->ReceiveBuffer . $Data);
        // Rest vom Stream wieder in den Empfangsbuffer schieben, Müll ohne Endzeichen begrenzen.
        $this->ReceiveBuffer = (strlen($Tail) > self::MaxReceiveBuffer) ? '' : $Tail;

        foreach ($Packets as $Packet) {
            $BridgeFrame = \SIRO\BridgeFrame::Parse($Packet);
            if ($BridgeFrame === null) {
                $this->SendDebug('Invalid packet', $Packet, 0);
                continue;
            }
            $this->SendDebug('Receive', $BridgeFrame, 0);
            $OwnAddress = $this->BridgeAddress;
            if (($OwnAddress != \SIRO\Protocol::BroadcastAddress) && ($BridgeFrame->Address != $OwnAddress)) {
                $this->SendDebug('Ignore', 'Packet of other bridge', 0);
                continue;
            }
            if ($BridgeFrame->Command == \SIRO\BridgeCommand::Device) {
                $DeviceFrame = \SIRO\DeviceFrame::Parse($BridgeFrame->Data);
                if ($DeviceFrame === null) {
                    $this->SendDebug('Invalid device packet', $BridgeFrame->Data, 0);
                    continue;
                }
                if ($this->SendQueueUpdate($DeviceFrame)) {
                    continue;
                }
                $this->CollectSearchResult($DeviceFrame);
                $this->SendDebug('Event', $DeviceFrame, 0);
                $this->SendDataToChildren($DeviceFrame->ToJSONStringForDevice());
                continue;
            }
            if ($this->PendingBridgeCommand == $BridgeFrame->Command) {
                $this->PendingBridgeCommand = '';
                $this->ResponseFrame = $BridgeFrame;
            }
        }
        return '';
    }

    /**
     * Wird ausgeführt wenn sich der Status vom Parent ändert.
     */
    protected function IOChangeState(int $State): void
    {
        $this->SetTimerInterval(\SIRO\Timer::KeepAlive, 0);
        $this->BridgeAddress = $this->ConfiguredBridgeAddress();
        if ($State != IS_ACTIVE) {
            $this->SetSummary(\SIRO\Protocol::BroadcastAddress);
            $this->SetStatus(IS_INACTIVE);
            return;
        }
        // Folgeanfragen nach einem Fehler unterlassen, sonst entstehen Doppelmeldungen.
        if (!$this->StartConnection() || !$this->SetAutoUpdateMode()) {
            $this->SetStatus(self::StatusBridgeNotFound);
            return;
        }
        $this->SetStatus(IS_ACTIVE);
        $this->SetTimerInterval(\SIRO\Timer::KeepAlive, $this->ReadPropertyInteger(\SIRO\Property::KeepAliveInterval) * 1000);
        // Die Zustände der Geräte in einem eigenen Thread nacheinander abrufen.
        $this->RegisterOnceTimer(
            \SIRO\Timer::RefreshDevices,
            'IPS_RequestAction(' . $this->InstanceID . ',"' . \SIRO\Action::RefreshDevices . '",true);'
        );
    }

    /**
     * Setzt alle Buffer der Kommunikation zurück.
     */
    private function InitBuffers(): void
    {
        $this->ReceiveBuffer = '';
        $this->PendingBridgeCommand = '';
        $this->ResponseFrame = null;
        $this->BridgeAddress = $this->ConfiguredBridgeAddress();
        $this->ReplyDeviceFrames = [];
        $this->LastSend = 0.0;
        $this->SearchResult = null;
        $this->SearchFinished = true;
    }

    /**
     * Liefert die eingestellte Adresse der Bridge, 000 wenn die Bridge gesucht werden soll.
     */
    private function ConfiguredBridgeAddress(): string
    {
        $Address = $this->ReadPropertyString(\SIRO\Property::BridgeAddress);
        return (preg_match('/^\d{3}$/', $Address) === 1) ? $Address : \SIRO\Protocol::BroadcastAddress;
    }

    /**
     * Sucht die Bridge (bzw. fragt die eingestellte Adresse an) und liest Adresse sowie Firmware.
     */
    private function StartConnection(): bool
    {
        $Response = $this->SendBridgeRequest(\SIRO\BridgeCommand::Version, \SIRO\Protocol::Query);
        if ($Response === null) {
            return false;
        }
        $this->BridgeAddress = $Response->Address;
        $this->SetSummary($Response->Address);
        $this->SetValue(\SIRO\Variables::Firmware, $Response->Data);
        return true;
    }

    /**
     * Schaltet die automatischen Statusmeldungen der Geräte ein.
     */
    private function SetAutoUpdateMode(): bool
    {
        $Response = $this->SendBridgeRequest(\SIRO\BridgeCommand::UpdateMode, '1');
        if ($Response === null) {
            return false;
        }
        if ($Response->Data != '1') {
            echo $this->Translate('Bridge refused the status update mode.') . PHP_EOL;
            return false;
        }
        return true;
    }

    /**
     * Prüft zyklisch, ob die Bridge noch antwortet und ob die automatischen Statusmeldungen noch eingeschaltet sind
     * (z.B. nach einem Neustart der Bridge).
     */
    private function KeepAlive(): void
    {
        if ($this->GetStatus() != IS_ACTIVE) {
            return;
        }
        // Nach einem Neustart der Bridge läuft der Timer einmal kürzer.
        $this->SetTimerInterval(\SIRO\Timer::KeepAlive, $this->ReadPropertyInteger(\SIRO\Property::KeepAliveInterval) * 1000);
        $Response = $this->SendBridgeRequest(\SIRO\BridgeCommand::UpdateMode, \SIRO\Protocol::Query);
        if ($Response === null) {
            $this->ConnectionLost();
            return;
        }
        if ($Response->Data != '1') {
            $this->SendDebug('KeepAlive', 'Status update mode was off', 0);
            $this->SetAutoUpdateMode();
        }
    }

    /**
     * Setzt den Fehlerstatus. Das erneute Verbinden übernimmt Symcon über ApplyChanges.
     */
    private function ConnectionLost(): void
    {
        $this->SetTimerInterval(\SIRO\Timer::KeepAlive, 0);
        $this->SetStatus(self::StatusConnectionLost);
    }

    /**
     * Liest nach dem Verbinden die Position aller Geräte der Bridge und verteilt sie an die Geräte-Instanzen.
     * So fragen nicht alle Instanzen gleichzeitig selbst an. Fehler erscheinen nur im Debug.
     */
    private function RefreshDevices(): void
    {
        $Addresses = array_column($this->SearchDevices() ?? [], 'Address');
        $this->SendDebug('Refresh devices', $Addresses, 0);
        foreach ($Addresses as $Address) {
            if ($this->GetStatus() != IS_ACTIVE) {
                return;
            }
            [$Error, $Response] = $this->DeviceRequest(new \SIRO\DeviceFrame(\SIRO\DeviceCommand::ReportState, $Address, \SIRO\Protocol::Query));
            if (($Error != '') || ($Response === null) || ($Response->Command != \SIRO\DeviceCommand::ReportState)) {
                $this->SendDebug('Refresh failed', $Address . ' ' . $Error, 0);
                continue;
            }
            $this->SendDataToChildren($Response->ToJSONStringForDevice());
        }
    }

    /**
     * Fragt die Geräteliste der Bridge ab.
     *
     * @return array|null Geräte, je Eintrag ['Address' => string, 'Type' => string]; null wenn die Suche fehlschlug.
     */
    private function SearchDevices(): ?array
    {
        if (!$this->EnterBus()) {
            return null;
        }
        try {
            $this->SearchFinished = false;
            $this->SearchResult = [];
            $Request = new \SIRO\DeviceFrame(\SIRO\DeviceCommand::Version, \SIRO\Protocol::BroadcastAddress, \SIRO\Protocol::Query, false);
            if (!$this->SendToBridge(new \SIRO\BridgeFrame(\SIRO\BridgeCommand::Device, $this->BridgeAddress, $Request->EncodeFrame()))) {
                return null;
            }
            $End = microtime(true) + (\SIRO\Protocol::SearchTimeout / 1000);
            do {
                if ($this->SearchFinished) {
                    return $this->SearchResult ?? [];
                }
                usleep(5000);
            } while (microtime(true) < $End);
            return null;
        } finally {
            $this->SearchResult = null;
            $this->SearchFinished = true;
            $this->LeaveBus();
        }
    }

    /**
     * Sammelt die Antworten auf die Gerätesuche des Splitters.
     */
    private function CollectSearchResult(\SIRO\DeviceFrame $DeviceFrame): void
    {
        if ($DeviceFrame->Command != \SIRO\DeviceCommand::Version) {
            return;
        }
        $Result = $this->SearchResult;
        if (!is_array($Result) || $this->SearchFinished) {
            return;
        }
        if ($DeviceFrame->Address == \SIRO\Protocol::EndOfListAddress) {
            $this->SearchFinished = true;
            return;
        }
        // Die Daten nennen Typ und Firmware des Motors, z.B. U10.
        $Result[] = ['Address' => $DeviceFrame->Address, 'Type' => $DeviceFrame->Data];
        $this->SearchResult = $Result;
    }

    /**
     * Sendet eine Anfrage an ein Gerät und wartet auf dessen Antwort.
     * Meldet das Gerät beschäftigt (bz), wird die Anfrage wiederholt.
     *
     * @return array{0: string, 1: ?\SIRO\DeviceFrame} Englischer Fehlertext (leer wenn kein Fehler) und die Antwort des Gerätes.
     */
    private function DeviceRequest(\SIRO\DeviceFrame $Request): array
    {
        if ($this->GetStatus() != IS_ACTIVE) {
            return [\SIRO\SendError::NotConnected, null];
        }
        if (!$this->EnterBus()) {
            return [\SIRO\SendError::Blocked, null];
        }
        try {
            $BridgeFrame = new \SIRO\BridgeFrame(\SIRO\BridgeCommand::Device, $this->BridgeAddress, $Request->EncodeFrame());
            if (!$Request->needResponse) {
                return [$this->SendToBridge($BridgeFrame) ? '' : \SIRO\SendError::NotConnected, null];
            }
            $Response = null;
            for ($Try = 0; $Try <= \SIRO\Protocol::BusyRetries; $Try++) {
                if ($Try > 0) {
                    $this->SendDebug('Device busy', 'Retry ' . $Try, 0);
                    usleep($this->ReadPropertyInteger(\SIRO\Property::SendInterval) * \SIRO\Protocol::BusyRetryFactor * 1000);
                }
                $this->SendQueuePush($Request);
                try {
                    if (!$this->SendToBridge($BridgeFrame)) {
                        return [\SIRO\SendError::NotConnected, null];
                    }
                    $Response = $this->WaitForResponse($Request->Address);
                } finally {
                    // Die Anfrage immer entfernen, sonst gilt die nächste Meldung des Gerätes als Antwort.
                    $this->SendQueueRemove($Request->Address);
                }
                if (($Response === null) || ($Response->Command != \SIRO\DeviceCommand::Error) || ($Response->Data != \SIRO\DeviceError::Busy)) {
                    break;
                }
            }
            if ($Response === null) {
                $this->SendDebug('Timeout', $Request, 0);
                // Die Bridge meldet nicht erreichbare Geräte selbst (nl). Kommt gar nichts, die Bridge prüfen.
                if ($this->BridgeRequest(\SIRO\BridgeCommand::Version, \SIRO\Protocol::Query) === null) {
                    $this->ConnectionLost();
                    return [\SIRO\SendError::NotConnected, null];
                }
                return [\SIRO\SendError::Timeout, null];
            }
            $this->SendDebug('Answer for device', $Response, 0);
            return ['', $Response];
        } finally {
            $this->LeaveBus();
        }
    }

    /**
     * Sendet eine Anfrage an die Bridge und wartet auf die Antwort.
     * Fehler werden ausgegeben.
     *
     * @return \SIRO\BridgeFrame|null Antwort der Bridge, null im Fehlerfall.
     */
    private function SendBridgeRequest(string $Command, string $Data): ?\SIRO\BridgeFrame
    {
        if (!$this->EnterBus()) {
            echo $this->Translate('Send is blocked.') . PHP_EOL;
            return null;
        }
        try {
            if (!$this->HasActiveParent()) {
                echo $this->Translate('IO not connected.') . PHP_EOL;
                return null;
            }
            $Response = $this->BridgeRequest($Command, $Data);
            if ($Response === null) {
                echo $this->Translate('Bridge does not answer.') . PHP_EOL;
            }
            return $Response;
        } finally {
            $this->LeaveBus();
        }
    }

    /**
     * Sendet eine Anfrage an die Bridge und wartet auf die Antwort. Der Bus muss bereits belegt sein.
     *
     * @return \SIRO\BridgeFrame|null Antwort der Bridge, null wenn sie nicht antwortet.
     */
    private function BridgeRequest(string $Command, string $Data): ?\SIRO\BridgeFrame
    {
        try {
            $this->ResponseFrame = null;
            $this->PendingBridgeCommand = $Command;
            if (!$this->SendToBridge(new \SIRO\BridgeFrame($Command, $this->BridgeAddress, $Data))) {
                return null;
            }
            // Nach Zeit warten, nicht nach Durchläufen: usleep dauert je nach System deutlich länger als angegeben.
            $End = microtime(true) + (\SIRO\Protocol::BridgeTimeout / 1000);
            do {
                $Response = $this->ResponseFrame;
                if ($Response instanceof \SIRO\BridgeFrame) {
                    $this->ResponseFrame = null;
                    $this->SendDebug('Response', $Response, 0);
                    return $Response;
                }
                usleep(1000);
            } while (microtime(true) < $End);
            return null;
        } finally {
            $this->PendingBridgeCommand = '';
        }
    }

    /**
     * Belegt den Bus für eine Anfrage. Andere Anfragen warten so lange.
     *
     * @return bool false wenn der Bus nicht rechtzeitig frei wurde.
     */
    private function EnterBus(): bool
    {
        return IPS_SemaphoreEnter($this->BusSemaphore(), \SIRO\Protocol::BusTimeout);
    }

    /**
     * Gibt den Bus wieder frei.
     */
    private function LeaveBus(): void
    {
        IPS_SemaphoreLeave($this->BusSemaphore());
    }

    /**
     * Name der Semaphore für den Bus dieser Instanz.
     */
    private function BusSemaphore(): string
    {
        return __CLASS__ . '.' . $this->InstanceID . '.' . \SIRO\Locks::Bus;
    }

    /**
     * Sendet ein Paket über die IO-Instanz und hält dabei die Pause zum vorherigen Befehl ein.
     * Der Bus muss bereits belegt sein.
     *
     * @return bool false wenn kein aktiver Parent vorhanden ist.
     */
    private function SendToBridge(\SIRO\BridgeFrame $BridgeFrame): bool
    {
        if (!$this->HasActiveParent()) {
            return false;
        }
        $Wait = ($this->LastSend + ($this->ReadPropertyInteger(\SIRO\Property::SendInterval) / 1000)) - microtime(true);
        if ($Wait > 0) {
            usleep((int) ceil($Wait * 1000000));
        }
        $this->SendDebug('Send', $BridgeFrame, 0);
        @$this->SendDataToParent($BridgeFrame->ToJSONStringForIO());
        $this->LastSend = microtime(true);
        return true;
    }

    /**
     * Merkt eine Anfrage an ein Gerät vor, damit ReceiveData die Antwort zuordnen kann.
     */
    private function SendQueuePush(\SIRO\DeviceFrame $Request): void
    {
        if (!$this->lock(\SIRO\Locks::DeviceRequests)) {
            $this->SendDebug('ERROR', 'Could not lock device requests', 0);
            return;
        }
        $Requests = $this->ReplyDeviceFrames;
        $Requests[$Request->Address] = ['Command' => $Request->Command, 'Response' => null];
        $this->ReplyDeviceFrames = $Requests;
        $this->unlock(\SIRO\Locks::DeviceRequests);
    }

    /**
     * Legt ein empfangenes Paket als Antwort ab, wenn es zu einer offenen Anfrage passt.
     *
     * @return bool true wenn das Paket eine Antwort war, false wenn es ein Ereignis ist.
     */
    private function SendQueueUpdate(\SIRO\DeviceFrame $DeviceFrame): bool
    {
        if (!$this->lock(\SIRO\Locks::DeviceRequests)) {
            return false;
        }
        try {
            $Requests = $this->ReplyDeviceFrames;
            if (!array_key_exists($DeviceFrame->Address, $Requests)) {
                return false;
            }
            $Request = $Requests[$DeviceFrame->Address];
            if (($Request['Response'] !== null) || !$DeviceFrame->IsResponseTo($Request['Command'])) {
                return false;
            }
            $Requests[$DeviceFrame->Address]['Response'] = $DeviceFrame;
            $this->ReplyDeviceFrames = $Requests;
            return true;
        } finally {
            $this->unlock(\SIRO\Locks::DeviceRequests);
        }
    }

    /**
     * Wartet auf die Antwort eines Gerätes, welche ReceiveData in einem anderen Thread ablegt.
     */
    private function WaitForResponse(string $Address): ?\SIRO\DeviceFrame
    {
        $End = microtime(true) + (\SIRO\Protocol::DeviceTimeout / 1000);
        do {
            $Requests = $this->ReplyDeviceFrames;
            if (!array_key_exists($Address, $Requests)) {
                return null;
            }
            if ($Requests[$Address]['Response'] !== null) {
                return $Requests[$Address]['Response'];
            }
            usleep(5000);
        } while (microtime(true) < $End);
        return null;
    }

    /**
     * Entfernt die offene Anfrage eines Gerätes.
     */
    private function SendQueueRemove(string $Address): void
    {
        if (!$this->lock(\SIRO\Locks::DeviceRequests)) {
            $this->SendDebug('ERROR', 'Could not lock device requests', 0);
            return;
        }
        $Requests = $this->ReplyDeviceFrames;
        unset($Requests[$Address]);
        $this->ReplyDeviceFrames = $Requests;
        $this->unlock(\SIRO\Locks::DeviceRequests);
    }
}
