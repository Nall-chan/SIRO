<?php

declare(strict_types=1);

namespace SIRO\Tests;

require_once __DIR__ . '/../libs/SIROClass.php';

use SIRO\BridgeCommand;
use SIRO\BridgeFrame;
use SIRO\DeviceCommand;
use SIRO\DeviceError;
use SIRO\DeviceFrame;
use SIRO\Payload;
use SIRO\Protocol;
use SIRO\StreamParser;

/**
 * Simuliert eine SIRO Bridge mit Geräten nach der Herstellerdoku "Gateway RS485 interface" (2019/08/16).
 * Wird von den Unit-Tests und vom Testskript im Symcon-System genutzt, da keine Hardware vorhanden ist.
 */
class BridgeSimulator
{
    public string $Address = '123';
    public string $Firmware = '0.6.6';
    public string $UpdateMode = '0';

    /**
     * Geräte, Schlüssel ist die Adresse.
     * Type: Typ und Firmware aus der Geräteliste, Error: Fehlercode mit dem jede Anfrage beantwortet wird,
     * Silent: true wenn das Gerät nicht antwortet, Voltage: Spannung in 1/100 V oder null (Gerät meldet dann einen Fehler).
     */
    public array $Devices = [
        '001' => ['Type' => 'U10', 'Name' => 'DM25LE/S', 'Level' => 84, 'Tilt' => 0, 'Voltage' => 1054, 'Error' => '', 'Silent' => false],
        '002' => ['Type' => 'Z10', 'Name' => 'Kitchen', 'Level' => 0, 'Tilt' => 90, 'Voltage' => 1200, 'Error' => '', 'Silent' => false]
    ];

    /**
     * Verarbeitet gesendete Daten und liefert die Antwort der Bridge.
     */
    public function Respond(string $Stream): string
    {
        $Reply = '';
        [$Packets] = StreamParser::Split($Stream);
        foreach ($Packets as $Packet) {
            $Frame = BridgeFrame::Parse($Packet);
            if ($Frame === null) {
                continue;
            }
            if (($Frame->Address != $this->Address) && !(($Frame->Address == Protocol::BroadcastAddress) && ($Frame->Command == BridgeCommand::Version))) {
                continue;
            }
            switch ($Frame->Command) {
                case BridgeCommand::Version:
                    $Reply .= $this->Bridge(BridgeCommand::Version, $this->Firmware);
                    break;
                case BridgeCommand::UpdateMode:
                    if ($Frame->Data != Protocol::Query) {
                        $this->UpdateMode = $Frame->Data;
                    }
                    $Reply .= $this->Bridge(BridgeCommand::UpdateMode, $this->UpdateMode);
                    break;
                case BridgeCommand::Address:
                    $this->Address = $Frame->Data;
                    $Reply .= $this->Bridge(BridgeCommand::Address, $Frame->Data);
                    break;
                case BridgeCommand::Reboot:
                    $Reply .= $this->Bridge(BridgeCommand::Reboot, '');
                    break;
                case BridgeCommand::Device:
                    $Request = DeviceFrame::Parse($Frame->Data);
                    if ($Request !== null) {
                        $Reply .= $this->Device($Request);
                    }
                    break;
            }
        }
        return $Reply;
    }

    /**
     * Erzeugt die Statusmeldung, die ein Gerät nach dem Ende einer Fahrt von sich aus sendet.
     */
    public function Report(string $Address): string
    {
        $Device = $this->Devices[$Address];
        return $this->DeviceReply($Address, DeviceCommand::ReportState, Payload::Number($Device['Level']) . DeviceCommand::Tilt . Payload::Number($Device['Tilt']));
    }

    private function Bridge(string $Command, string $Data): string
    {
        return (new BridgeFrame($Command, $this->Address, $Data))->EncodeFrame();
    }

    private function DeviceReply(string $Address, string $Command, string $Data): string
    {
        return $this->Bridge(BridgeCommand::Device, (new DeviceFrame($Command, $Address, $Data))->EncodeFrame());
    }

    private function Device(DeviceFrame $Request): string
    {
        $Address = $Request->Address;
        if (($Request->Command == DeviceCommand::Version) && ($Address == Protocol::BroadcastAddress)) {
            $Reply = '';
            foreach ($this->Devices as $DeviceAddress => $Device) {
                $Reply .= $this->DeviceReply((string) $DeviceAddress, DeviceCommand::Version, $Device['Type']);
            }
            return $Reply . $this->DeviceReply(Protocol::EndOfListAddress, DeviceCommand::Version, '000');
        }
        if (!isset($this->Devices[$Address])) {
            return $this->DeviceReply($Address, DeviceCommand::Error, DeviceError::NotExists);
        }
        $Device = &$this->Devices[$Address];
        if ($Device['Silent']) {
            return '';
        }
        if ($Device['Error'] != '') {
            return $this->DeviceReply($Address, DeviceCommand::Error, $Device['Error']);
        }
        switch ($Request->Command) {
            case DeviceCommand::Open:
                $Device['Level'] = Protocol::MinLevel;
                break;
            case DeviceCommand::Close:
                $Device['Level'] = Protocol::MaxLevel;
                break;
            case DeviceCommand::Lift:
                $Position = Payload::Position($Request->Data);
                if ($Position === null) {
                    return $this->DeviceReply($Address, DeviceCommand::Error, DeviceError::Undefined);
                }
                $Device['Level'] = $Position['Level'];
                $Device['Tilt'] = $Position['Tilt'] ?? $Device['Tilt'];
                break;
            case DeviceCommand::Tilt:
                $Device['Tilt'] = (int) $Request->Data;
                break;
            case DeviceCommand::ReportState:
                return $this->Report($Address);
            case DeviceCommand::Power:
                if ($Device['Voltage'] === null) {
                    return $this->DeviceReply($Address, DeviceCommand::Error, DeviceError::Undefined);
                }
                return $this->DeviceReply($Address, DeviceCommand::Power, sprintf('Vc%05d', $Device['Voltage']));
            case DeviceCommand::AliasName:
                if ($Request->Data != Protocol::Query) {
                    $Device['Name'] = $Request->Data;
                }
                return $this->DeviceReply($Address, DeviceCommand::AliasName, $Device['Name']);
        }
        // Fahrkommandos werden unverändert bestätigt.
        return $this->DeviceReply($Address, $Request->Command, $Request->Data);
    }
}
