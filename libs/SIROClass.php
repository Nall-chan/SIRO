<?php

declare(strict_types=1);

namespace SIRO;

/**
 * @addtogroup siro
 * @{
 *
 * @package       SIRO
 * @file          SIROClass.php
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2020-2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 * @version       1.50
 */

/**
 * GUIDs der Module und des Datenaustausch.
 */
class GUID
{
    public const Splitter = '{BC63861A-BEA5-9F77-FC6D-977665E8D839}';
    public const RollerBlind = '{742F943E-F3E2-0E3E-8F3D-9ACDDC379D26}';
    public const Configurator = '{6C11D868-D4A8-501D-ED21-676F59B4A740}';
    public const SerialPort = '{6DC3D946-0D31-450F-A8C6-C42DB8D7D4F1}';
    public const ClientSocket = '{3CFF0FD9-E306-41DB-9B5A-9D06D38576C3}';
    public const SendToIO = '{79827379-F36E-4ADA-8A95-5F8D1DC92FA9}';
    public const SendToSplitter = '{5138E7A2-ECEE-ED0E-2DFF-759D556AD9CB}';
    public const SendToDevice = '{656600E1-FC88-50CD-EBEC-6B8A9BA157FA}';
}

/**
 * Namen der Eigenschaften der Instanzen.
 */
class Property
{
    public const Address = 'Address';
    public const PositionFeedback = 'PositionFeedback';
    public const Tilt = 'Tilt';
    public const BridgeAddress = 'BridgeAddress';
    public const SendInterval = 'SendInterval';
    public const KeepAliveInterval = 'KeepAliveInterval';
}

/**
 * Namen der Timer.
 */
class Timer
{
    public const KeepAlive = 'KeepAlive';
    public const RefreshDevices = 'RefreshDevices';
}

/**
 * Idents der Statusvariablen.
 */
class Variables
{
    public const Firmware = 'FIRMWARE';
    public const Control = 'CONTROL';
    public const Level = 'LEVEL';
    public const Tilt = 'TILT';
    public const Power = 'POWER';
    public const Reachable = 'REACHABLE';
}

/**
 * Idents für interne Aufrufe über RequestAction.
 */
class Action
{
    public const RequestPower = 'RequestPower';
    public const KeepAlive = 'KeepAlive';
    public const RefreshDevices = 'RefreshDevices';
}

/**
 * Namen der Semaphoren.
 */
class Locks
{
    public const Bus = 'Bus';
    public const DeviceRequests = 'DeviceRequests';
}

/**
 * Feste Werte des Protokolls.
 */
class Protocol
{
    public const Start = '!';
    public const End = ';';
    public const Query = '?';
    /** Adresse für Suchanfragen (Bridge und Geräte). */
    public const BroadcastAddress = '000';
    /** Geräteadresse, welche das Ende der Geräteliste markiert. */
    public const EndOfListAddress = 'FFF';
    public const MinLevel = 0;
    public const MaxLevel = 100;
    public const MinTilt = 0;
    public const MaxTilt = 180;
    /** Wartezeit auf die Antwort der Bridge in Millisekunden. */
    public const BridgeTimeout = 2000;
    /** Wartezeit auf die Antwort eines Gerätes in Millisekunden. */
    public const DeviceTimeout = 5000;
    /** Wartezeit auf das Ende der Geräteliste in Millisekunden. */
    public const SearchTimeout = 5000;
    /** Maximale Wartezeit auf den freien Bus in Millisekunden. */
    public const BusTimeout = 20000;
    /** Wiederholungen, wenn ein Gerät beschäftigt meldet (bz). */
    public const BusyRetries = 2;
    /** Pause vor einer Wiederholung als Vielfaches der Sendepause. */
    public const BusyRetryFactor = 5;

    /** Nummer der dritten Position (Favorit), die Herstellerdoku kennt nur f1. */
    public const ThirdPosition = '1';

    /** Wartezeit in Sekunden nach einem Neustart der Bridge, bis die Verbindung geprüft wird (Annahme). */
    public const RebootCheckDelay = 15;
}

/**
 * Fehlertexte, welche der Splitter an die Geräte-Instanzen meldet.
 * Die Texte werden von der Geräte-Instanz übersetzt und ausgegeben.
 */
class SendError
{
    public const NotConnected = 'Bridge is not connected.';
    public const Blocked = 'Device is busy with another request.';
    public const Timeout = 'No answer from device.';
    public const Invalid = 'Invalid request.';
}

/**
 * Kommandos der Bridge.
 */
class BridgeCommand
{
    public const Version = 'V';
    public const Address = 'G';
    public const UpdateMode = 'C';
    public const Reboot = 'R';
    public const Device = 'D';

    /**
     * Liefert den Klartext eines Kommandos für die Debug-Ausgabe.
     */
    public static function ToString(string $Command): string
    {
        switch ($Command) {
            case self::Address:
                return 'Address';
            case self::Device:
                return 'Device';
            case self::Reboot:
                return 'Reboot';
            case self::UpdateMode:
                return 'Status update mode';
            case self::Version:
                return 'Version';
            default:
                return 'unknown command';
        }
    }
}

/**
 * Ein Datenpaket von oder zur Bridge: !<Adresse><Kommando><Daten>;
 */
class BridgeFrame
{
    /**
     * @param string $Command Kommando als ein Zeichen.
     * @param string $Address Adresse der Bridge, drei Zeichen.
     * @param string $Data    Nutzdaten.
     */
    public function __construct(public string $Command, public string $Address = Protocol::BroadcastAddress, public string $Data = '')
    {
    }

    /**
     * Zerlegt ein empfangenes Paket (mit Startzeichen, ohne Endzeichen).
     *
     * @return self|null null wenn das Paket ungültig ist.
     */
    public static function Parse(string $Packet): ?self
    {
        if ((strlen($Packet) < 5) || ($Packet[0] != Protocol::Start)) {
            return null;
        }
        return new self($Packet[4], substr($Packet, 1, 3), substr($Packet, 5));
    }

    /**
     * Liefert das Paket für den Versand an die Bridge.
     */
    public function EncodeFrame(): string
    {
        return Protocol::Start . $this->Address . $this->Command . $this->Data . Protocol::End;
    }

    /**
     * Liefert das Paket für den Datenaustausch mit der IO-Instanz.
     */
    public function ToJSONStringForIO(): string
    {
        return json_encode([
            'DataID' => GUID::SendToIO,
            'Buffer' => bin2hex($this->EncodeFrame())
        ]);
    }
}

/**
 * Zerlegt den Datenstrom der Bridge in einzelne Pakete.
 */
class StreamParser
{
    /**
     * @param string $Stream Bisher nicht verarbeitete Daten inklusive der neu empfangenen.
     *
     * @return array{0: string[], 1: string} Vollständige Pakete (ohne Endzeichen) und der unvollständige Rest.
     */
    public static function Split(string $Stream): array
    {
        $Parts = explode(Protocol::End, $Stream);
        $Tail = (string) array_pop($Parts);
        // Ein Rest ohne Startzeichen kann nie ein gültiges Paket werden.
        $Start = strpos($Tail, Protocol::Start);
        $Tail = ($Start === false) ? '' : substr($Tail, $Start);
        $Packets = [];
        foreach ($Parts as $Part) {
            // Störungen vor dem letzten Startzeichen verwerfen.
            $Start = strrpos($Part, Protocol::Start);
            if ($Start === false) {
                continue;
            }
            $Packets[] = substr($Part, $Start);
        }
        return [$Packets, $Tail];
    }
}

/**
 * Kommandos der Geräte (Motoren).
 */
class DeviceCommand
{
    public const Version = 'v';
    public const Open = 'o';
    public const Stop = 's';
    public const Close = 'c';
    public const Lift = 'm';
    public const Tilt = 'b';
    public const ThirdPosition = 'f';
    public const ReportState = 'r';
    public const Power = 'p';
    public const AliasName = 'N';
    public const Error = 'E';

    /**
     * Liefert den Klartext eines Kommandos für die Debug-Ausgabe.
     */
    public static function ToString(string $Command): string
    {
        switch ($Command) {
            case self::Version:
                return 'VERSION';
            case self::Open:
                return 'OPEN';
            case self::Stop:
                return 'STOP';
            case self::Close:
                return 'CLOSE';
            case self::Lift:
                return 'LIFT';
            case self::Tilt:
                return 'TILT';
            case self::ThirdPosition:
                return 'THIRD_POSITION';
            case self::ReportState:
                return 'REPORT_STATE';
            case self::Power:
                return 'POWER';
            case self::AliasName:
                return 'ALIAS_NAME';
            case self::Error:
                return 'ERROR';
            default:
                return 'unknown command';
        }
    }
}

/**
 * Fehlercodes der Geräte (Daten eines Paketes mit dem Kommando E).
 */
class DeviceError
{
    public const Busy = 'bz';
    public const DeviceLimit = 'df';
    public const NotExists = 'np';
    public const NoLimits = 'nc';
    public const MasterHallSensor = 'mh';
    public const SlaveHallSensor = 'sh';
    public const UpperObstacle = 'or';
    public const LowerObstacle = 'cr';
    public const PowerLow = 'pl';
    public const PowerHigh = 'ph';
    public const Offline = 'nl';
    public const Undefined = 'ec';

    /**
     * Englische Texte der Fehlercodes, sie werden über die locale.json der Geräte-Instanz übersetzt.
     */
    public const Messages = [
        self::Busy             => 'Device is busy.',
        self::DeviceLimit      => 'Maximum number of devices reached.',
        self::NotExists        => 'Device does not exist.',
        self::NoLimits         => 'Device has no position limits set.',
        self::MasterHallSensor => 'Master hall sensor error.',
        self::SlaveHallSensor  => 'Slave hall sensor error.',
        self::UpperObstacle    => 'Obstacle detected while opening.',
        self::LowerObstacle    => 'Obstacle detected while closing.',
        self::PowerLow         => 'Supply voltage too low.',
        self::PowerHigh        => 'Supply voltage too high.',
        self::Offline          => 'Device is offline.',
        self::Undefined        => 'Undefined device error.'
    ];

    public const Unknown = 'Unknown device error.';

    /**
     * Liefert den englischen Text zu einem Fehlercode.
     */
    public static function ToString(string $Error): string
    {
        return self::Messages[$Error] ?? self::Unknown;
    }
}

/**
 * Ein Datenpaket von oder zu einem Gerät: <Adresse><Kommando><Daten>
 * Es wird als Daten eines BridgeFrame mit dem Kommando D übertragen.
 */
class DeviceFrame
{
    /**
     * @param string $Command      Kommando als ein Zeichen.
     * @param string $Address      Adresse des Gerätes, drei Zeichen.
     * @param string $Data         Nutzdaten.
     * @param bool   $needResponse true wenn auf eine Antwort gewartet werden muss.
     */
    public function __construct(public string $Command, public string $Address = Protocol::BroadcastAddress, public string $Data = '', public bool $needResponse = true)
    {
    }

    /**
     * Zerlegt die Daten eines empfangenen BridgeFrame.
     *
     * @return self|null null wenn die Daten kein gültiges Paket sind.
     */
    public static function Parse(string $Data): ?self
    {
        if (strlen($Data) < 4) {
            return null;
        }
        return new self($Data[3], substr($Data, 0, 3), substr($Data, 4), false);
    }

    /**
     * Erzeugt das Objekt aus den Daten des Datenaustausch (Array bzw. JSON-Objekt).
     *
     * @return self|null null wenn Felder fehlen.
     */
    public static function FromArray(mixed $Data): ?self
    {
        if (!is_array($Data) || !isset($Data['DeviceCommand'], $Data['DeviceAddress'], $Data['Data'])) {
            return null;
        }
        if (!is_string($Data['DeviceCommand']) || !is_string($Data['DeviceAddress']) || !is_string($Data['Data']) || (strlen($Data['DeviceCommand']) != 1)) {
            return null;
        }
        return new self($Data['DeviceCommand'], $Data['DeviceAddress'], $Data['Data'], (bool) ($Data['needResponse'] ?? false));
    }

    /**
     * Liefert die Felder für den Datenaustausch.
     */
    public function ToArray(): array
    {
        return [
            'DeviceCommand' => $this->Command,
            'DeviceAddress' => $this->Address,
            'Data'          => $this->Data,
            'needResponse'  => $this->needResponse
        ];
    }

    /**
     * Prüft ob dieses Paket die Antwort auf eine Anfrage sein kann.
     * Geräte melden ihre Position auch unaufgefordert (r), solche Pakete sind keine Antwort auf z.B. ein Fahrkommando.
     *
     * @param string $RequestCommand Kommando der Anfrage.
     */
    public function IsResponseTo(string $RequestCommand): bool
    {
        return ($this->Command == $RequestCommand) || ($this->Command == DeviceCommand::Error);
    }

    public function ToJSONStringForSplitter(): string
    {
        return json_encode(['DataID' => GUID::SendToSplitter] + $this->ToArray());
    }

    public function ToJSONStringForDevice(): string
    {
        return json_encode(['DataID' => GUID::SendToDevice] + $this->ToArray());
    }

    /**
     * Liefert das Paket als Daten für ein BridgeFrame.
     */
    public function EncodeFrame(): string
    {
        return $this->Address . $this->Command . $this->Data;
    }
}

/**
 * Antwort des Splitters auf eine Anfrage einer Geräte-Instanz (Rückgabe von ForwardData).
 */
class SendResult
{
    /**
     * Erzeugt die Rückgabe für ForwardData.
     *
     * @param DeviceFrame|null $Response Antwort des Gerätes, null wenn keine erwartet wurde oder ein Fehler auftrat.
     * @param string           $Error    Englischer Fehlertext, leer wenn kein Fehler auftrat.
     * @param string           $Bridge   Adresse der Bridge des Splitters.
     * @param array|null       $Devices  Ergebnis einer Gerätesuche, je Eintrag ['Address' => string, 'Type' => string].
     */
    public static function Encode(?DeviceFrame $Response, string $Error = '', string $Bridge = '', ?array $Devices = null): string
    {
        return json_encode([
            'Error'    => $Error,
            'Response' => ($Response === null) ? null : $Response->ToArray(),
            'Bridge'   => $Bridge,
            'Devices'  => $Devices
        ]);
    }

    /**
     * Zerlegt die Rückgabe von SendDataToParent für eine Gerätesuche.
     *
     * @return array{0: string, 1: array, 2: string} Fehlertext (leer wenn kein Fehler), Geräte und Adresse der Bridge.
     */
    public static function DecodeSearch(string $Result): array
    {
        $Data = json_decode($Result, true);
        if (!is_array($Data) || !array_key_exists('Error', $Data)) {
            return [SendError::NotConnected, [], ''];
        }
        $Error = (string) $Data['Error'];
        if (($Error == '') && !is_array($Data['Devices'] ?? null)) {
            $Error = SendError::Timeout;
        }
        return [$Error, ($Error == '') ? $Data['Devices'] : [], (string) ($Data['Bridge'] ?? '')];
    }

    /**
     * Zerlegt die Rückgabe von SendDataToParent.
     *
     * @return array{0: string, 1: ?DeviceFrame} Fehlertext (leer wenn kein Fehler) und die Antwort des Gerätes.
     */
    public static function Decode(string $Result): array
    {
        $Data = json_decode($Result, true);
        if (!is_array($Data) || !array_key_exists('Error', $Data)) {
            // Der Splitter hat nichts geliefert (z.B. nicht verbunden).
            return [SendError::NotConnected, null];
        }
        return [(string) $Data['Error'], DeviceFrame::FromArray($Data['Response'] ?? null)];
    }
}

/**
 * Wertet die Daten der Antworten von Geräten aus.
 */
class Payload
{
    /**
     * Position aus einer Statusmeldung (r084b000) oder der Antwort auf ein Fahrkommando (050b150).
     *
     * @return array{Level: ?int, Tilt: ?int}|null null wenn die Daten ungültig sind.
     */
    public static function Position(string $Data): ?array
    {
        if (!preg_match('/^(\d{3})(?:' . DeviceCommand::Tilt . '(\d{3}))?$/', $Data, $Parts)) {
            return null;
        }
        return [
            'Level' => (int) $Parts[1],
            'Tilt'  => isset($Parts[2]) ? (int) $Parts[2] : null
        ];
    }

    /**
     * Spannung in Volt aus der Antwort auf die Abfrage pVc? (Vc01054 = 10,54 V, laut Herstellerdoku).
     *
     * @return float|null null wenn die Daten ungültig sind.
     */
    public static function Voltage(string $Data): ?float
    {
        if (!preg_match('/^Vc(\d{1,5})$/', $Data, $Parts)) {
            return null;
        }
        return ((int) $Parts[1]) / 100;
    }

    /**
     * Formatiert einen Wert dreistellig für Fahrkommandos.
     */
    public static function Number(int $Value): string
    {
        return sprintf('%03d', $Value);
    }
}

/**
 * Erweitert die Debug-Ausgabe um die Darstellung von Datenpaketen.
 */
trait DebugHelper
{
    /**
     * Debug-Ausgabe, zerlegt Datenpakete, Arrays und Objekte in einzelne Zeilen.
     *
     * @param string $Message Überschrift.
     * @param mixed  $Data    Daten.
     * @param int    $Format  0 für Text, 1 für Hex.
     */
    protected function SendDebug(string $Message, mixed $Data, int $Format): bool
    {
        if ($Data instanceof BridgeFrame) {
            $this->SendDebug($Message . ':Bridge:Address', $Data->Address, 0);
            $this->SendDebug($Message . ':Bridge:Command', BridgeCommand::ToString($Data->Command), 0);
            $this->SendDebug($Message . ':Bridge:Data', $Data->Data, $Format);
        } elseif ($Data instanceof DeviceFrame) {
            $this->SendDebug($Message . ':Device:Address', $Data->Address, 0);
            $this->SendDebug($Message . ':Device:Command', DeviceCommand::ToString($Data->Command), 0);
            $this->SendDebug($Message . ':Device:needResponse', $Data->needResponse, 0);
            $this->SendDebug($Message . ':Device:Data', $Data->Data, $Format);
        } elseif (is_array($Data)) {
            if (count($Data) == 0) {
                $this->SendDebug($Message, '[EMPTY]', 0);
            } elseif (count($Data) > 25) {
                $this->SendDebug($Message, array_slice($Data, 0, 20), 0);
                $this->SendDebug($Message . ':CUT', '-------------CUT-----------------', 0);
                $this->SendDebug($Message, array_slice($Data, -5, null, true), 0);
            } else {
                foreach ($Data as $Key => $DebugData) {
                    $this->SendDebug($Message . ':' . $Key, $DebugData, 0);
                }
            }
        } elseif (is_object($Data)) {
            if (count(get_object_vars($Data)) == 0) {
                $this->SendDebug($Message, '[EMPTY]', 0);
            }
            foreach ($Data as $Key => $DebugData) {
                $this->SendDebug($Message . '->' . $Key, $DebugData, 0);
            }
        } elseif (is_bool($Data)) {
            parent::SendDebug($Message, ($Data ? 'TRUE' : 'FALSE'), 0);
        } else {
            if (IPS_GetKernelRunlevel() == KR_READY) {
                parent::SendDebug($Message, (string) $Data, $Format);
            } else {
                $this->LogMessage($Message . ':' . (string) $Data, KL_DEBUG);
            }
        }
        return true;
    }
}
/* @} */
