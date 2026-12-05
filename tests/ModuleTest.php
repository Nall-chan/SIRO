<?php

declare(strict_types=1);

include_once __DIR__ . '/stubs/autoload.php';
require_once __DIR__ . '/BridgeSimulator.php';

use PHPUnit\Framework\TestCase;
use SIRO\GUID;
use SIRO\Tests\BridgeSimulator;
use SIRO\Variables;

/**
 * Prüft die drei Module als echte Instanzen an einer simulierten Bridge.
 */
class ModuleTest extends TestCase
{
    private const TestBridge = '{0D6A2C1F-8B1E-4F6C-A3C4-2B3B7C9E5D22}';

    private BridgeSimulator $Bridge;
    private int $IoID;
    private int $SplitterID;

    protected function setUp(): void
    {
        IPS\Kernel::reset();
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/../library.json');
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/TestBridge/library.json');
        parent::setUp();

        $this->Bridge = new BridgeSimulator();
        $Bridge = $this->Bridge;
        SIROTestBridge::$Sent = [];
        SIROTestBridge::$Responder = fn (string $Frame): string => $Bridge->Respond($Frame);

        $this->IoID = IPS_CreateInstance(self::TestBridge);
        IPS_ApplyChanges($this->IoID);
        $this->SplitterID = IPS_CreateInstance(GUID::Splitter);
        IPS_ConnectInstance($this->SplitterID, $this->IoID);
        // Ohne Sendepause, sonst dauert jeder Test unnötig lange.
        IPS_SetConfiguration($this->SplitterID, json_encode(['SendInterval' => 0]));
        IPS_ApplyChanges($this->SplitterID);
    }

    // ---------------------------------------------------------------- Splitter

    public function testSplitterConnects(): void
    {
        $this->assertSame(IS_ACTIVE, IPS_GetInstance($this->SplitterID)['InstanceStatus']);
        // Suche über die Broadcast-Adresse, danach Statusmeldungen mit der gefundenen Adresse einschalten.
        // Zuletzt liest der Splitter die Geräteliste und die Position aller Geräte.
        $this->assertSame(['!000V?;', '!123C1;', '!123D000v?;', '!123D001r?;', '!123D002r?;'], SIROTestBridge::$Sent);
        $this->assertSame('0.6.6', $this->Value($this->SplitterID, Variables::Firmware));
        $this->assertSame('123', IPS_GetObject($this->SplitterID)['ObjectSummary']);
        $this->assertSame('1', $this->Bridge->UpdateMode);
    }

    public function testSplitterReportsMissingBridge(): void
    {
        SIROTestBridge::$Responder = null;
        $this->expectOutputString('Bridge does not answer.' . PHP_EOL);
        IPS_ApplyChanges($this->SplitterID);
        $this->assertSame(IS_EBASE + 1, IPS_GetInstance($this->SplitterID)['InstanceStatus']);
    }

    public function testSplitterRefreshesDevicesAfterConnect(): void
    {
        $Blind = $this->CreateBlind('001');
        $Other = $this->CreateBlind('002');
        $this->Bridge->Devices['001']['Level'] = 33;
        $this->Bridge->Devices['002']['Error'] = 'nl';
        SIROTestBridge::$Sent = [];
        // Ein nicht erreichbares Gerät erzeugt beim Erstabruf keine Fehlermeldung.
        $this->expectOutputString('');
        IPS_ApplyChanges($this->SplitterID);
        $this->assertSame(
            ['!000V?;', '!123C1;', '!123D000v?;', '!123D001r?;', '!123D001pVc?;', '!123D002r?;'],
            SIROTestBridge::$Sent
        );
        $this->assertSame(33, $this->Value($Blind, Variables::Level));
        $this->assertSame(0, $this->Value($Other, Variables::Level));
    }

    public function testSplitterWaitsBetweenCommands(): void
    {
        IPS_SetConfiguration($this->SplitterID, json_encode(['SendInterval' => 150]));
        IPS_ApplyChanges($this->SplitterID);
        $Blind = $this->CreateBlind('001');
        $Intf = IPS\InstanceManager::getInstanceInterface($Blind);
        $Times = [];
        $Bridge = $this->Bridge;
        SIROTestBridge::$Responder = function (string $Frame) use ($Bridge, &$Times): string
        {
            $Times[] = microtime(true);
            return $Bridge->Respond($Frame);
        };
        $this->assertTrue($Intf->Open());
        $this->assertTrue($Intf->Close());
        $this->assertTrue($Intf->Stop());
        $this->assertCount(3, $Times);
        $this->assertGreaterThanOrEqual(0.149, $Times[1] - $Times[0]);
        $this->assertGreaterThanOrEqual(0.149, $Times[2] - $Times[1]);
    }

    public function testSplitterRepeatsRequestIfDeviceIsBusy(): void
    {
        $Blind = $this->CreateBlind('001');
        $Intf = IPS\InstanceManager::getInstanceInterface($Blind);
        $Bridge = $this->Bridge;
        $Busy = 1;
        SIROTestBridge::$Responder = function (string $Frame) use ($Bridge, &$Busy): string
        {
            if ($Busy > 0) {
                $Busy--;
                return '!123D001Ebz;';
            }
            return $Bridge->Respond($Frame);
        };
        SIROTestBridge::$Sent = [];
        $this->assertTrue($Intf->Move(40));
        $this->assertSame(['!123D001m040;', '!123D001m040;'], SIROTestBridge::$Sent);
        $this->assertSame(40, $this->Value($Blind, Variables::Level));

        // Bleibt das Gerät beschäftigt, wird nach zwei Wiederholungen der Fehler gemeldet.
        $Busy = 10;
        SIROTestBridge::$Sent = [];
        $this->expectOutputString('Device is busy.' . PHP_EOL);
        $this->assertFalse($Intf->Move(50));
        $this->assertCount(3, SIROTestBridge::$Sent);
        $this->assertSame(40, $this->Value($Blind, Variables::Level));
    }

    public function testSplitterDetectsLostConnection(): void
    {
        $Blind = $this->CreateBlind('001');
        $Intf = IPS\InstanceManager::getInstanceInterface($Blind);
        // Die Bridge antwortet gar nicht mehr, auch nicht auf die Prüfung nach dem Timeout.
        SIROTestBridge::$Responder = null;
        SIROTestBridge::$Sent = [];
        $this->expectOutputString('Bridge is not connected.' . PHP_EOL . 'Instance has no active parent.' . PHP_EOL);
        $this->assertFalse($Intf->Open());
        $this->assertSame(['!123D001o;', '!123V?;'], SIROTestBridge::$Sent);
        $this->assertSame(IS_EBASE + 2, IPS_GetInstance($this->SplitterID)['InstanceStatus']);
        // Im Fehlerstatus wird nicht mehr gesendet.
        $this->assertFalse($Intf->Close());
        $this->assertCount(2, SIROTestBridge::$Sent);
    }

    public function testSplitterKeepAliveRestoresUpdateMode(): void
    {
        // Nach einem Neustart der Bridge sind die Statusmeldungen aus.
        $this->Bridge->UpdateMode = '0';
        SIROTestBridge::$Sent = [];
        IPS_RequestAction($this->SplitterID, 'KeepAlive', true);
        $this->assertSame(['!123C?;', '!123C1;'], SIROTestBridge::$Sent);
        $this->assertSame('1', $this->Bridge->UpdateMode);
        SIROTestBridge::$Sent = [];
        IPS_RequestAction($this->SplitterID, 'KeepAlive', true);
        $this->assertSame(['!123C?;'], SIROTestBridge::$Sent);
        $this->assertSame(IS_ACTIVE, IPS_GetInstance($this->SplitterID)['InstanceStatus']);
    }

    public function testSplitterKeepAliveDetectsLostConnection(): void
    {
        SIROTestBridge::$Responder = null;
        $this->expectOutputString('Bridge does not answer.' . PHP_EOL);
        IPS_RequestAction($this->SplitterID, 'KeepAlive', true);
        $this->assertSame(IS_EBASE + 2, IPS_GetInstance($this->SplitterID)['InstanceStatus']);
    }

    public function testSplitterUsesConfiguredBridgeAddress(): void
    {
        // Zwei Bridges an einem Bus: Die andere (456) antwortet ebenfalls auf die Suche über 000.
        SIROTestBridge::$Sent = [];
        IPS_SetConfiguration($this->SplitterID, json_encode(['SendInterval' => 0, 'BridgeAddress' => '123']));
        IPS_ApplyChanges($this->SplitterID);
        $this->assertSame(IS_ACTIVE, IPS_GetInstance($this->SplitterID)['InstanceStatus']);
        $this->assertSame(['!123V?;', '!123C1;'], array_slice(SIROTestBridge::$Sent, 0, 2));

        // Eine Bridge mit dieser Adresse gibt es nicht.
        IPS_SetConfiguration($this->SplitterID, json_encode(['SendInterval' => 0, 'BridgeAddress' => '456']));
        $this->expectOutputString('Bridge does not answer.' . PHP_EOL);
        IPS_ApplyChanges($this->SplitterID);
        $this->assertSame(IS_EBASE + 1, IPS_GetInstance($this->SplitterID)['InstanceStatus']);
    }

    public function testSplitterRebootsBridge(): void
    {
        $Splitter = IPS\InstanceManager::getInstanceInterface($this->SplitterID);
        SIROTestBridge::$Sent = [];
        $this->assertTrue($Splitter->RebootBridge());
        $this->assertSame(['!123R;'], SIROTestBridge::$Sent);
        // Nach dem Neustart sind die Statusmeldungen aus, die nächste Prüfung schaltet sie wieder ein.
        $this->Bridge->UpdateMode = '0';
        IPS_RequestAction($this->SplitterID, 'KeepAlive', true);
        $this->assertSame('1', $this->Bridge->UpdateMode);
    }

    public function testSplitterParentConfiguration(): void
    {
        $Splitter = IPS\InstanceManager::getInstanceInterface($this->SplitterID);
        // Kein serieller Port: nichts vorgeben.
        $this->assertSame('{}', $Splitter->GetConfigurationForParent());
        $Parents = json_decode($Splitter->GetCompatibleParents(), true);
        $this->assertSame('require', $Parents['type']);
        $this->assertSame(GUID::SerialPort, $Parents['moduleIDs'][0]);
    }

    public function testSplitterIgnoresOtherBridgeAndGarbage(): void
    {
        $Blind = $this->CreateBlind('001');
        $this->assertSame(84, $this->Value($Blind, Variables::Level));
        $this->Push('!456D001r010b020;');
        $this->Push(';;!12;xyz;!123D00;');
        $this->assertSame(84, $this->Value($Blind, Variables::Level));
        // Ein in zwei Teilen empfangenes Paket wird zusammengesetzt.
        $this->Push('!123D001r01');
        $this->Push('0b020;');
        $this->assertSame(10, $this->Value($Blind, Variables::Level));
        $this->assertSame(20, $this->Value($Blind, Variables::Tilt));
    }

    // ---------------------------------------------------------------- Rollo

    public function testBlindReadsStateOnApply(): void
    {
        $Blind = $this->CreateBlind('001');
        $this->assertSame(IS_ACTIVE, IPS_GetInstance($Blind)['InstanceStatus']);
        $this->assertSame(84, $this->Value($Blind, Variables::Level));
        $this->assertSame(0, $this->Value($Blind, Variables::Tilt));
        $this->assertSame(10.54, $this->Value($Blind, Variables::Power));
        $this->assertSame(['!123D001r?;', '!123D001pVc?;'], array_slice(SIROTestBridge::$Sent, 5));
    }

    public function testBlindRemovesUnusedLegacyProfile(): void
    {
        IPS_CreateVariableProfile('SIRO.Tilt', VARIABLETYPE_INTEGER);
        $this->CreateBlind('001');
        $this->assertFalse(IPS_VariableProfileExists('SIRO.Tilt'));
    }

    public function testBlindKeepsLegacyProfileUsedByUser(): void
    {
        IPS_CreateVariableProfile('SIRO.Tilt', VARIABLETYPE_INTEGER);
        $VariableID = IPS_CreateVariable(VARIABLETYPE_INTEGER);
        IPS_SetVariableCustomProfile($VariableID, 'SIRO.Tilt');
        $this->CreateBlind('001');
        // Der Nutzer verwendet das Profil noch an einer eigenen Variable.
        $this->assertTrue(IPS_VariableProfileExists('SIRO.Tilt'));
    }

    public function testBlindShowsFirmwareFromDeviceList(): void
    {
        $Blind = $this->CreateBlind('001');
        $Other = $this->CreateBlind('002');
        $this->assertSame('', $this->Value($Blind, Variables::Firmware));
        // Nach dem Verbinden liest der Splitter die Geräteliste.
        IPS_ApplyChanges($this->SplitterID);
        $this->assertSame('U10', $this->Value($Blind, Variables::Firmware));
        $this->assertSame('Z10', $this->Value($Other, Variables::Firmware));
    }

    public function testOneWayMotorHasOnlyControl(): void
    {
        SIROTestBridge::$Sent = [];
        $Blind = $this->CreateBlind('001', ['PositionFeedback' => false]);
        $Intf = IPS\InstanceManager::getInstanceInterface($Blind);
        $this->assertSame(IS_ACTIVE, IPS_GetInstance($Blind)['InstanceStatus']);
        $this->assertSame(['CONTROL', 'FIRMWARE'], $this->Idents($Blind));
        // Ein Einweg-Motor meldet keine Position, es wird nichts abgefragt.
        $this->assertSame([], SIROTestBridge::$Sent);
        $this->assertTrue($Intf->Close());
        $this->assertSame(['!123D001c;'], SIROTestBridge::$Sent);
        // Statusmeldungen werden ignoriert und lösen keine Spannungsabfrage aus.
        $this->Push('!123D001r023b070;');
        $this->assertSame(['!123D001c;'], SIROTestBridge::$Sent);
        $Message = 'Not available: The motor is configured without position feedback.' . PHP_EOL;
        $this->expectOutputString(str_repeat($Message, 4));
        $this->assertFalse($Intf->Move(50));
        $this->assertFalse($Intf->Tilt(50));
        $this->assertFalse($Intf->MoveTilt(50, 50));
        $this->assertFalse($Intf->RequestState());
        $this->assertSame(['!123D001c;'], SIROTestBridge::$Sent);
    }

    public function testMotorWithoutSlatsHasNoTilt(): void
    {
        $Blind = $this->CreateBlind('001', ['Tilt' => false]);
        $Intf = IPS\InstanceManager::getInstanceInterface($Blind);
        $this->assertSame(['CONTROL', 'FIRMWARE', 'LEVEL', 'POWER', 'REACHABLE'], $this->Idents($Blind));
        $this->assertSame(84, $this->Value($Blind, Variables::Level));
        // Eine Statusmeldung mit Neigung setzt nur die Höhe.
        $this->Push('!123D001r023b070;');
        $this->assertSame(23, $this->Value($Blind, Variables::Level));
        $this->assertTrue($Intf->Move(60));
        SIROTestBridge::$Sent = [];
        $Message = 'Not available: The motor is configured without slats.' . PHP_EOL;
        $this->expectOutputString($Message . $Message);
        $this->assertFalse($Intf->Tilt(50));
        $this->assertFalse($Intf->MoveTilt(50, 50));
        $this->assertSame([], SIROTestBridge::$Sent);
    }

    public function testDisablingOptionsRemovesVariables(): void
    {
        $Blind = $this->CreateBlind('001');
        $this->assertSame(['CONTROL', 'FIRMWARE', 'LEVEL', 'POWER', 'REACHABLE', 'TILT'], $this->Idents($Blind));
        IPS_SetConfiguration($Blind, json_encode(['Address' => '001', 'PositionFeedback' => false]));
        IPS_ApplyChanges($Blind);
        $this->assertSame(['CONTROL', 'FIRMWARE'], $this->Idents($Blind));
        IPS_SetConfiguration($Blind, json_encode(['Address' => '001', 'PositionFeedback' => true]));
        IPS_ApplyChanges($Blind);
        $this->assertSame(['CONTROL', 'FIRMWARE', 'LEVEL', 'POWER', 'REACHABLE', 'TILT'], $this->Idents($Blind));
    }

    public function testControlFollowsStatusReportAndFavorite(): void
    {
        $Blind = $this->CreateBlind('001');
        $Intf = IPS\InstanceManager::getInstanceInterface($Blind);
        $this->assertTrue($Intf->Close());
        $this->assertSame(4, $this->Value($Blind, Variables::Control));
        // Der Motor meldet seine Position, wenn er steht.
        $this->Push('!123D001r100b000;');
        $this->assertSame(2, $this->Value($Blind, Variables::Control));
        SIROTestBridge::$Sent = [];
        $this->assertTrue($Intf->MoveToFavorite());
        IPS_RequestAction($Blind, Variables::Control, 3);
        $this->assertSame(['!123D001f1;', '!123D001f1;'], SIROTestBridge::$Sent);
        $this->assertSame(3, $this->Value($Blind, Variables::Control));
    }

    public function testReachableFollowsAnswers(): void
    {
        $Blind = $this->CreateBlind('001');
        $Intf = IPS\InstanceManager::getInstanceInterface($Blind);
        $this->assertTrue($this->Value($Blind, Variables::Reachable));
        $this->Bridge->Devices['001']['Error'] = 'nl';
        $this->expectOutputString('Device is offline.' . PHP_EOL . 'Device has no position limits set.' . PHP_EOL);
        $this->assertFalse($Intf->Open());
        $this->assertFalse($this->Value($Blind, Variables::Reachable));
        // Ein anderer Fehler kommt vom Motor selbst, er ist also erreichbar.
        $this->Bridge->Devices['001']['Error'] = 'nc';
        $this->assertFalse($Intf->Move(10));
        $this->assertTrue($this->Value($Blind, Variables::Reachable));
        $this->Bridge->Devices['001']['Error'] = 'nl';
        $this->Bridge->Devices['001']['Voltage'] = null;
        // Auch die stille Spannungsabfrage erkennt das fehlende Gerät, eine Statusmeldung setzt es zurück.
        IPS_RequestAction($Blind, 'RequestPower', true);
        $this->assertFalse($this->Value($Blind, Variables::Reachable));
        $this->Bridge->Devices['001']['Error'] = '';
        $this->Push('!123D001r010b000;');
        $this->assertTrue($this->Value($Blind, Variables::Reachable));
    }

    public function testBlindWithoutAddressIsInactive(): void
    {
        $Blind = IPS_CreateInstance(GUID::RollerBlind);
        IPS_ConnectInstance($Blind, $this->SplitterID);
        IPS_ApplyChanges($Blind);
        $this->assertSame(IS_INACTIVE, IPS_GetInstance($Blind)['InstanceStatus']);
        $this->expectOutputString('No address configured.' . PHP_EOL);
        $this->assertFalse(IPS\InstanceManager::getInstanceInterface($Blind)->Open());
    }

    public function testBlindCommands(): void
    {
        $Blind = $this->CreateBlind('001');
        $Intf = IPS\InstanceManager::getInstanceInterface($Blind);
        SIROTestBridge::$Sent = [];
        $this->assertTrue($Intf->Open());
        $this->assertSame(0, $this->Value($Blind, Variables::Control));
        $this->assertTrue($Intf->Stop());
        $this->assertSame(2, $this->Value($Blind, Variables::Control));
        $this->assertTrue($Intf->Close());
        $this->assertSame(4, $this->Value($Blind, Variables::Control));
        $this->assertTrue($Intf->Move(80));
        $this->assertSame(80, $this->Value($Blind, Variables::Level));
        $this->assertTrue($Intf->Tilt(70));
        $this->assertSame(70, $this->Value($Blind, Variables::Tilt));
        $this->assertTrue($Intf->MoveTilt(50, 150));
        $this->assertSame(50, $this->Value($Blind, Variables::Level));
        $this->assertSame(150, $this->Value($Blind, Variables::Tilt));
        $this->assertSame(
            ['!123D001o;', '!123D001s;', '!123D001c;', '!123D001m080;', '!123D001b070;', '!123D001m050b150;'],
            SIROTestBridge::$Sent
        );
    }

    public function testBlindRequestAction(): void
    {
        $Blind = $this->CreateBlind('001');
        SIROTestBridge::$Sent = [];
        // Die Visualisierung liefert Werte nicht immer als Integer.
        IPS_RequestAction($Blind, Variables::Level, 30.0);
        IPS_RequestAction($Blind, Variables::Tilt, '45');
        IPS_RequestAction($Blind, Variables::Control, 4);
        $this->assertSame(['!123D001m030;', '!123D001b045;', '!123D001c;'], SIROTestBridge::$Sent);
        $this->expectOutputString('Invalid value' . PHP_EOL . 'Invalid ident' . PHP_EOL);
        IPS_RequestAction($Blind, Variables::Control, 1);
        IPS_RequestAction($Blind, 'UNKNOWN', 1);
    }

    public function testBlindRejectsValuesOutOfRange(): void
    {
        $Blind = $this->CreateBlind('001');
        $Intf = IPS\InstanceManager::getInstanceInterface($Blind);
        SIROTestBridge::$Sent = [];
        $this->expectOutputString(
            'Level must be between 0 and 100.' . PHP_EOL .
            'Level must be between 0 and 100.' . PHP_EOL .
            'Tilt must be between 0 and 180.' . PHP_EOL .
            'Tilt must be between 0 and 180.' . PHP_EOL
        );
        $this->assertFalse($Intf->Move(-1));
        $this->assertFalse($Intf->Move(101));
        $this->assertFalse($Intf->Tilt(181));
        $this->assertFalse($Intf->MoveTilt(50, -1));
        $this->assertSame([], SIROTestBridge::$Sent);
    }

    public function testBlindReportsDeviceError(): void
    {
        $Blind = $this->CreateBlind('001');
        $Intf = IPS\InstanceManager::getInstanceInterface($Blind);
        $this->Bridge->Devices['001']['Error'] = 'nl';
        $this->expectOutputString('Device is offline.' . PHP_EOL . 'Unknown device error.' . PHP_EOL);
        $this->assertFalse($Intf->Open());
        // Ein Fehlercode, den die Doku nicht kennt, darf keinen Absturz auslösen.
        $this->Bridge->Devices['001']['Error'] = 'zz';
        $this->assertFalse($Intf->Move(10));
        $this->assertSame(84, $this->Value($Blind, Variables::Level));
    }

    public function testBlindReportsTimeoutAndStaysUsable(): void
    {
        $Blind = $this->CreateBlind('001');
        $Intf = IPS\InstanceManager::getInstanceInterface($Blind);
        $this->Bridge->Devices['001']['Silent'] = true;
        $this->expectOutputString('No answer from device.' . PHP_EOL);
        $this->assertFalse($Intf->Open());
        // Nach dem Timeout darf das Gerät nicht gesperrt bleiben.
        $this->Bridge->Devices['001']['Silent'] = false;
        $this->assertTrue($Intf->Close());
    }

    public function testBlindWithoutVoltageStaysSilent(): void
    {
        $this->Bridge->Devices['001']['Voltage'] = null;
        // Die Spannungsabfrage ist optional: kein Fehler, keine Ausgabe.
        $this->expectOutputString('');
        $Blind = $this->CreateBlind('001');
        $this->assertTrue(IPS\InstanceManager::getInstanceInterface($Blind)->RequestState());
        $this->assertSame(84, $this->Value($Blind, Variables::Level));
        $this->assertSame(0.0, $this->Value($Blind, Variables::Power));
    }

    public function testBlindReceivesStatusReport(): void
    {
        $Blind = $this->CreateBlind('001');
        $Other = $this->CreateBlind('002');
        $this->Bridge->Devices['001']['Voltage'] = 990;
        SIROTestBridge::$Sent = [];
        $this->Push('!123D001r023b070;');
        $this->assertSame(23, $this->Value($Blind, Variables::Level));
        $this->assertSame(70, $this->Value($Blind, Variables::Tilt));
        // Nach der Statusmeldung wird die Spannung gelesen.
        $this->assertSame(['!123D001pVc?;'], SIROTestBridge::$Sent);
        $this->assertSame(9.9, $this->Value($Blind, Variables::Power));
        // Das andere Gerät bleibt unverändert.
        $this->assertSame(0, $this->Value($Other, Variables::Level));
        $this->assertSame(90, $this->Value($Other, Variables::Tilt));
    }

    public function testBlindReportWithoutTiltKeepsTilt(): void
    {
        $Blind = $this->CreateBlind('002');
        $this->Push('!123D002r055;');
        $this->assertSame(55, $this->Value($Blind, Variables::Level));
        $this->assertSame(90, $this->Value($Blind, Variables::Tilt));
    }

    public function testStatusReportIsNotTakenAsAnswer(): void
    {
        $Blind = $this->CreateBlind('001');
        $Bridge = $this->Bridge;
        // Das Gerät meldet erst seine alte Position und bestätigt danach das Kommando.
        SIROTestBridge::$Responder = function (string $Frame) use ($Bridge): string
        {
            $Reply = $Bridge->Respond($Frame);
            return str_contains($Frame, 'm080') ? '!123D001r011b022;' . $Reply : $Reply;
        };
        $this->assertTrue(IPS\InstanceManager::getInstanceInterface($Blind)->Move(80));
        // Die Bestätigung gilt, die Statusmeldung wurde als Ereignis verarbeitet und nicht verschluckt.
        $this->assertSame(80, $this->Value($Blind, Variables::Level));
        $this->assertSame(22, $this->Value($Blind, Variables::Tilt));
    }

    public function testBlindFilterIsSetBeforeKernelIsReady(): void
    {
        $Blind = $this->CreateBlind('001');
        $this->assertSame('.*"DeviceAddress":"001".*', IPS\InstanceManager::getInstanceInterface($Blind)->GetReceiveDataFilter());
        // Die Stubs melden immer KR_READY, daher den Quelltext prüfen: Der Filter steht vor der Abfrage des Runlevel.
        $Source = file_get_contents(__DIR__ . '/../SIRO Roller blind/module.php');
        $Apply = substr($Source, strpos($Source, 'function ApplyChanges'), 2500);
        $this->assertLessThan(strpos($Apply, 'IPS_GetKernelRunlevel'), strpos($Apply, 'SetReceiveDataFilter($Filter)'));
    }

    public function testConfiguratorListsDevices(): void
    {
        $Blind = $this->CreateBlind('002');
        IPS_SetName($Blind, 'Küche');
        // Die Instanz ohne Gerät meldet beim Übernehmen, dass die Bridge das Gerät nicht kennt.
        $this->expectOutputString('Device does not exist.' . PHP_EOL);
        $Orphan = $this->CreateBlind('009');
        $this->Bridge->Devices['003'] = ['Type' => 'Z10', 'Name' => '', 'Level' => 0, 'Tilt' => 0, 'Voltage' => 0, 'Error' => 'nl', 'Silent' => false];
        $Values = array_column($this->ConfiguratorValues(), null, 'Address');
        $this->assertSame(['001', '002', '003', '009'], array_keys($Values));

        // Neues Gerät: Der Name aus der Bridge wird Name der Instanz.
        $this->assertSame(0, $Values['001']['instanceID']);
        $this->assertSame('DM25LE/S', $Values['001']['name']);
        $this->assertSame(['moduleID' => GUID::RollerBlind, 'configuration' => ['Address' => '001']], $Values['001']['create']);
        $this->assertSame('U10', $Values['001']['Type']);
        // Die Zusammenfassung zeigt die Adresse der Bridge.
        $Configurators = IPS_GetInstanceListByModuleID(GUID::Configurator);
        $this->assertSame('123', IPS_GetObject($Configurators[0])['ObjectSummary']);
        $this->assertSame('', $Values['009']['Type']);
        // Vorhandene Instanz behält create, damit die Zeile nicht rot erscheint.
        $this->assertSame($Blind, $Values['002']['instanceID']);
        $this->assertSame('Küche', $Values['002']['name']);
        $this->assertArrayHasKey('create', $Values['002']);
        // Ein nicht erreichbares Gerät hat keinen Namen, der Fehlercode ist kein Name.
        $this->assertSame('', $Values['003']['name']);
        // Instanz ohne Gerät in der Bridge.
        $this->assertSame($Orphan, $Values['009']['instanceID']);
        $this->assertArrayNotHasKey('create', $Values['009']);
    }

    public function testConfiguratorSearchFails(): void
    {
        $Bridge = $this->Bridge;
        // Die Bridge beantwortet die Suche nicht.
        SIROTestBridge::$Responder = fn (string $Frame): string => str_contains($Frame, 'D000v?') ? '' : $Bridge->Respond($Frame);
        $Blind = $this->CreateBlind('001');
        $this->expectOutputString('');
        $Values = $this->ConfiguratorValues();
        // Ohne Geräteliste erscheint die vorhandene Instanz, es wird aber nichts als neu angeboten.
        $this->assertSame([$Blind], array_column($Values, 'instanceID'));
    }

    public function testConfiguratorColumnsMatchValues(): void
    {
        $Form = json_decode(file_get_contents(__DIR__ . '/../SIRO Configurator/form.json'), true);
        $Columns = array_column($Form['actions'][0]['columns'], 'name');
        $this->assertSame(['Address', 'Type', 'name', 'Location'], $Columns);
        foreach ($this->ConfiguratorValues() as $Value) {
            foreach ($Columns as $Column) {
                $this->assertArrayHasKey($Column, $Value);
            }
        }
    }

    public function testConfiguratorWithoutActiveParent(): void
    {
        IPS_SetConfiguration($this->IoID, '{}');
        IPS\InstanceManager::getInstanceInterface($this->IoID)->SetStatusForTest(IS_INACTIVE);
        SIROTestBridge::$Sent = [];
        $ID = IPS_CreateInstance(GUID::Configurator);
        IPS_ConnectInstance($ID, $this->SplitterID);
        IPS_ApplyChanges($ID);
        $Start = microtime(true);
        $Form = json_decode(IPS\InstanceManager::getInstanceInterface($ID)->GetConfigurationForm(), true);
        // Ohne aktive Verbindung wird nicht gesucht und nicht gewartet.
        $this->assertLessThan(1.0, microtime(true) - $Start);
        $this->assertSame([], SIROTestBridge::$Sent);
        $this->assertTrue($Form['actions'][1]['visible']);
        $this->assertSame([], $Form['actions'][0]['values']);
    }

    private function CreateBlind(string $Address, array $Configuration = []): int
    {
        $ID = IPS_CreateInstance(GUID::RollerBlind);
        IPS_ConnectInstance($ID, $this->SplitterID);
        IPS_SetConfiguration($ID, json_encode(['Address' => $Address] + $Configuration));
        IPS_ApplyChanges($ID);
        return $ID;
    }

    /**
     * Liefert die Idents der Statusvariablen einer Instanz, sortiert.
     *
     * @return string[]
     */
    private function Idents(int $InstanceID): array
    {
        $Idents = [];
        foreach (IPS_GetChildrenIDs($InstanceID) as $ChildID) {
            $Idents[] = IPS_GetObject($ChildID)['ObjectIdent'];
        }
        sort($Idents);
        return $Idents;
    }

    private function Value(int $InstanceID, string $Ident): mixed
    {
        return GetValue(IPS_GetObjectIDByIdent($Ident, $InstanceID));
    }

    private function Push(string $Data): void
    {
        IPS\InstanceManager::getInstanceInterface($this->IoID)->Push($Data);
    }

    // ---------------------------------------------------------------- Konfigurator

    private function ConfiguratorValues(): array
    {
        $ID = IPS_CreateInstance(GUID::Configurator);
        IPS_ConnectInstance($ID, $this->SplitterID);
        IPS_ApplyChanges($ID);
        $Form = json_decode(IPS\InstanceManager::getInstanceInterface($ID)->GetConfigurationForm(), true);
        return $Form['actions'][0]['values'];
    }
}
