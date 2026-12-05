<?php

declare(strict_types=1);

require_once __DIR__ . '/../libs/SIROClass.php';
require_once __DIR__ . '/BridgeSimulator.php';

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SIRO\BridgeCommand;
use SIRO\BridgeFrame;
use SIRO\DeviceCommand;
use SIRO\DeviceError;
use SIRO\DeviceFrame;
use SIRO\Payload;
use SIRO\SendError;
use SIRO\SendResult;
use SIRO\StreamParser;
use SIRO\Tests\BridgeSimulator;

/**
 * Prüft die Protokollklassen mit den Beispielen der Herstellerdoku "Gateway RS485 interface" (2019/08/16)
 * und einem Mitschnitt eines Nutzers (07.10.2020, Bridge 123 mit den Geräten 001 bis 004).
 */
class ProtocolTest extends TestCase
{
    /**
     * Anfragen des Servers aus der Herstellerdoku: Bridge-Adresse, Bridge-Kommando, Gerät, Kommando, Daten.
     */
    public static function downlinkProvider(): array
    {
        return [
            'bridge query'  => ['!000V?;', '000', BridgeCommand::Version, null, null, '?'],
            'address edit'  => ['!123G456;', '123', BridgeCommand::Address, null, null, '456'],
            'reboot'        => ['!123R;', '123', BridgeCommand::Reboot, null, null, ''],
            'mode query'    => ['!123C?;', '123', BridgeCommand::UpdateMode, null, null, '?'],
            'mode set'      => ['!123C1;', '123', BridgeCommand::UpdateMode, null, null, '1'],
            'device search' => ['!123D000v?;', '123', BridgeCommand::Device, '000', DeviceCommand::Version, '?'],
            'open'          => ['!123D001o;', '123', BridgeCommand::Device, '001', DeviceCommand::Open, ''],
            'stop'          => ['!123D001s;', '123', BridgeCommand::Device, '001', DeviceCommand::Stop, ''],
            'close'         => ['!123D001c;', '123', BridgeCommand::Device, '001', DeviceCommand::Close, ''],
            'lift'          => ['!123D001m080;', '123', BridgeCommand::Device, '001', DeviceCommand::Lift, '080'],
            'tilt'          => ['!123D001b070;', '123', BridgeCommand::Device, '001', DeviceCommand::Tilt, '070'],
            'lift and tilt' => ['!123D001m050b150;', '123', BridgeCommand::Device, '001', DeviceCommand::Lift, '050b150'],
            'third'         => ['!123D001f1;', '123', BridgeCommand::Device, '001', DeviceCommand::ThirdPosition, '1'],
            'position'      => ['!123D001r?;', '123', BridgeCommand::Device, '001', DeviceCommand::ReportState, '?'],
            'voltage'       => ['!123D001pVc?;', '123', BridgeCommand::Device, '001', DeviceCommand::Power, 'Vc?'],
            'alias query'   => ['!111D001N?;', '111', BridgeCommand::Device, '001', DeviceCommand::AliasName, '?'],
            'alias set'     => ['!111D001NDM25LE/S;', '111', BridgeCommand::Device, '001', DeviceCommand::AliasName, 'DM25LE/S']
        ];
    }

    #[DataProvider('downlinkProvider')]
    public function testEncodeAndParse(string $Raw, string $BridgeAddress, string $BridgeCommand, ?string $DeviceAddress, ?string $DeviceCommand, string $Data): void
    {
        if ($DeviceAddress === null) {
            $Frame = new BridgeFrame($BridgeCommand, $BridgeAddress, $Data);
        } else {
            $Frame = new BridgeFrame($BridgeCommand, $BridgeAddress, (new DeviceFrame($DeviceCommand, $DeviceAddress, $Data))->EncodeFrame());
        }
        $this->assertSame($Raw, $Frame->EncodeFrame());
        $this->assertSame(bin2hex($Raw), json_decode($Frame->ToJSONStringForIO(), true)['Buffer']);

        $Parsed = BridgeFrame::Parse(substr($Raw, 0, -1));
        $this->assertNotNull($Parsed);
        $this->assertSame($BridgeAddress, $Parsed->Address);
        $this->assertSame($BridgeCommand, $Parsed->Command);
        if ($DeviceAddress === null) {
            $this->assertSame($Data, $Parsed->Data);
            return;
        }
        $Device = DeviceFrame::Parse($Parsed->Data);
        $this->assertNotNull($Device);
        $this->assertSame($DeviceAddress, $Device->Address);
        $this->assertSame($DeviceCommand, $Device->Command);
        $this->assertSame($Data, $Device->Data);
    }

    public function testParseBridgeAnswer(): void
    {
        $Frame = BridgeFrame::Parse('!123V0.4.9');
        $this->assertSame('123', $Frame->Address);
        $this->assertSame(BridgeCommand::Version, $Frame->Command);
        $this->assertSame('0.4.9', $Frame->Data);
    }

    public function testParseRejectsInvalidPackets(): void
    {
        $this->assertNull(BridgeFrame::Parse(''));
        $this->assertNull(BridgeFrame::Parse('!12'));
        $this->assertNull(BridgeFrame::Parse('!123'));
        $this->assertNull(BridgeFrame::Parse('x123V1'));
        $this->assertNull(DeviceFrame::Parse(''));
        $this->assertNull(DeviceFrame::Parse('001'));
    }

    public function testStreamSplitRecordedDeviceList(): void
    {
        // Mitschnitt: Die Geräteliste kommt in zwei Blöcken.
        [$Packets, $Tail] = StreamParser::Split('!123D001vU10;');
        $this->assertSame(['!123D001vU10'], $Packets);
        $this->assertSame('', $Tail);
        [$Packets, $Tail] = StreamParser::Split('!123D002vZ10;!123D003vZ10;!123D004vZ10;!123DFFFv000;');
        $this->assertSame(['!123D002vZ10', '!123D003vZ10', '!123D004vZ10', '!123DFFFv000'], $Packets);
        $this->assertSame('', $Tail);
    }

    public function testStreamSplitFragmentsAndNoise(): void
    {
        [$Packets, $Tail] = StreamParser::Split('!123D001r08');
        $this->assertSame([], $Packets);
        $this->assertSame('!123D001r08', $Tail);
        [$Packets, $Tail] = StreamParser::Split($Tail . '4b000;!123D0');
        $this->assertSame(['!123D001r084b000'], $Packets);
        $this->assertSame('!123D0', $Tail);
        // Störungen vor dem Startzeichen, leere Pakete und ein Rest ohne Startzeichen werden verworfen.
        [$Packets, $Tail] = StreamParser::Split("\x00xx!123C1;;abc;yy!123V0.6.6;zz");
        $this->assertSame(['!123C1', '!123V0.6.6'], $Packets);
        $this->assertSame('', $Tail);
    }

    public function testPosition(): void
    {
        $this->assertSame(['Level' => 84, 'Tilt' => 0], Payload::Position('084b000'));
        $this->assertSame(['Level' => 80, 'Tilt' => 180], Payload::Position('080b180'));
        $this->assertSame(['Level' => 80, 'Tilt' => null], Payload::Position('080'));
        $this->assertNull(Payload::Position(''));
        $this->assertNull(Payload::Position('nl'));
        $this->assertNull(Payload::Position('08b000'));
    }

    public function testVoltage(): void
    {
        // Herstellerdoku: pVc01054 = 10,54 V
        $this->assertSame(10.54, Payload::Voltage('Vc01054'));
        $this->assertNull(Payload::Voltage('01054'));
        $this->assertNull(Payload::Voltage('Vc'));
    }

    public function testNumber(): void
    {
        $this->assertSame('000', Payload::Number(0));
        $this->assertSame('080', Payload::Number(80));
        $this->assertSame('180', Payload::Number(180));
    }

    public function testResponseMatching(): void
    {
        $Echo = DeviceFrame::Parse('001m080');
        $Report = DeviceFrame::Parse('001r080b180');
        $Error = DeviceFrame::Parse('001Enl');
        $this->assertTrue($Echo->IsResponseTo(DeviceCommand::Lift));
        $this->assertTrue($Error->IsResponseTo(DeviceCommand::Lift));
        // Eine unaufgeforderte Statusmeldung ist keine Antwort auf ein Fahrkommando oder die Spannungsabfrage.
        $this->assertFalse($Report->IsResponseTo(DeviceCommand::Lift));
        $this->assertFalse($Report->IsResponseTo(DeviceCommand::Power));
        $this->assertTrue($Report->IsResponseTo(DeviceCommand::ReportState));
    }

    public function testErrorCodes(): void
    {
        // Alle Codes der Herstellerdoku haben einen eigenen Text.
        foreach (['bz', 'df', 'np', 'nc', 'mh', 'sh', 'or', 'cr', 'pl', 'ph', 'nl', 'ec'] as $Code) {
            $this->assertNotSame(DeviceError::Unknown, DeviceError::ToString($Code), $Code);
        }
        $this->assertSame(DeviceError::Unknown, DeviceError::ToString('xx'));
        $this->assertSame(DeviceError::Unknown, DeviceError::ToString(''));
    }

    public function testDataExchange(): void
    {
        $Frame = new DeviceFrame(DeviceCommand::Lift, '001', '080');
        $Json = json_decode($Frame->ToJSONStringForSplitter(), true);
        $this->assertSame('{5138E7A2-ECEE-ED0E-2DFF-759D556AD9CB}', $Json['DataID']);
        $Copy = DeviceFrame::FromArray($Json);
        $this->assertEquals($Frame, $Copy);
        $this->assertNull(DeviceFrame::FromArray(null));
        $this->assertNull(DeviceFrame::FromArray(['DeviceCommand' => 'm']));
        $this->assertNull(DeviceFrame::FromArray(['DeviceCommand' => 'mm', 'DeviceAddress' => '001', 'Data' => '']));
    }

    public function testSendResult(): void
    {
        [$Error, $Response] = SendResult::Decode(SendResult::Encode(DeviceFrame::Parse('001m080')));
        $this->assertSame('', $Error);
        $this->assertSame('080', $Response->Data);
        [$Error, $Response] = SendResult::Decode(SendResult::Encode(null, SendError::Timeout));
        $this->assertSame(SendError::Timeout, $Error);
        $this->assertNull($Response);
        // Liefert der Splitter nichts, ist er nicht verbunden.
        [$Error, $Response] = SendResult::Decode('');
        $this->assertSame(SendError::NotConnected, $Error);
        $this->assertNull($Response);
    }

    /**
     * Der Simulator muss die Beispiele der Herstellerdoku liefern, sonst sind die Instanz-Tests wertlos.
     */
    public function testSimulatorFollowsDocumentation(): void
    {
        $Bridge = new BridgeSimulator();
        $Bridge->Firmware = '0.4.9';
        $Bridge->Devices = [
            '123' => ['Type' => 'D10', 'Name' => 'DM25LE/S', 'Level' => 84, 'Tilt' => 0, 'Voltage' => 1054, 'Error' => '', 'Silent' => false],
            '124' => ['Type' => 'D10', 'Name' => '', 'Level' => 0, 'Tilt' => 0, 'Voltage' => 1054, 'Error' => 'nl', 'Silent' => false]
        ];
        $this->assertSame('!123V0.4.9;', $Bridge->Respond('!000V?;'));
        $this->assertSame('!123C0;', $Bridge->Respond('!123C?;'));
        $this->assertSame('!123C1;', $Bridge->Respond('!123C1;'));
        $this->assertSame('!123D123vD10;!123D124vD10;!123DFFFv000;', $Bridge->Respond('!123D000v?;'));
        $this->assertSame('!123D123r084b000;', $Bridge->Respond('!123D123r?;'));
        $this->assertSame('!123D123o;', $Bridge->Respond('!123D123o;'));
        $this->assertSame('!123D123m080;', $Bridge->Respond('!123D123m080;'));
        $this->assertSame('!123D123pVc01054;', $Bridge->Respond('!123D123pVc?;'));
        $this->assertSame('!123D123NDM25LE/S;', $Bridge->Respond('!123D123N?;'));
        $this->assertSame('!123D124Enl;', $Bridge->Respond('!123D124o;'));
        $this->assertSame('!123D999Enp;', $Bridge->Respond('!123D999o;'));
        // Pakete an eine andere Bridge bleiben unbeantwortet.
        $this->assertSame('', $Bridge->Respond('!456D123o;'));
    }
}
