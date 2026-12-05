<?php

declare(strict_types=1);

include_once __DIR__ . '/stubs/autoload.php';
require_once __DIR__ . '/BridgeSimulator.php';

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SIRO\GUID;
use SIRO\Tests\BridgeSimulator;

/**
 * Prüft Regeln, welche die Stubs nicht von selbst finden: Übersetzungen, Darstellungen und verbotene Aufrufe.
 */
class ConventionTest extends TestCase
{
    private const TestBridge = '{0D6A2C1F-8B1E-4F6C-A3C4-2B3B7C9E5D22}';

    public static function moduleProvider(): array
    {
        return [
            'Splitter'     => ['SIRO Splitter'],
            'Roller blind' => ['SIRO Roller blind'],
            'Configurator' => ['SIRO Configurator']
        ];
    }

    #[DataProvider('moduleProvider')]
    public function testModuleNameIsTranslated(string $Module): void
    {
        $Name = json_decode(file_get_contents(__DIR__ . '/../' . $Module . '/module.json'), true)['name'];
        $this->assertArrayHasKey($Name, self::Locale($Module));
    }

    #[DataProvider('moduleProvider')]
    public function testTextsAreTranslated(string $Module): void
    {
        $Locale = self::Locale($Module);
        $Source = file_get_contents(__DIR__ . '/../' . $Module . '/module.php');
        preg_match_all('/Translate\(\'([^\']+)\'\)/', $Source, $Matches);
        $Texts = $Matches[1];
        // Beschriftungen der Formulare
        $Form = file_get_contents(__DIR__ . '/../' . $Module . '/form.json');
        preg_match_all('/"caption":\s*"([^"]+)"/', $Form, $Matches);
        $Texts = array_merge($Texts, $Matches[1]);
        // Texte, die über Variablen übersetzt werden.
        if ($Module == 'SIRO Roller blind') {
            $Texts = array_merge(
                $Texts,
                array_values(\SIRO\DeviceError::Messages),
                [\SIRO\DeviceError::Unknown, 'No address configured.', 'Instance has no active parent.', 'Open', 'Stop', 'Close'],
                array_values((new ReflectionClass(\SIRO\SendError::class))->getConstants())
            );
        }
        if ($Module == 'SIRO Configurator') {
            $Texts[] = 'Instance has no active parent.';
        }
        $this->assertNotEmpty($Texts);
        foreach (array_unique($Texts) as $Text) {
            $this->assertArrayHasKey($Text, $Locale, $Module . ': ' . $Text);
        }
    }

    #[DataProvider('moduleProvider')]
    public function testNoForbiddenCalls(string $Module): void
    {
        $Source = file_get_contents(__DIR__ . '/../' . $Module . '/module.php');
        foreach (['trigger_error', 'RequireParent', 'ConnectParent(', 'ForceParent', 'IPS_Sleep', 'unserialize', 'set_error_handler'] as $Forbidden) {
            $this->assertStringNotContainsString($Forbidden, $Source, $Module . ' uses ' . $Forbidden);
        }
        $this->assertStringContainsString('function GetCompatibleParents', $Source);
    }

    /**
     * Öffentliche Methoden werden zu globalen Funktionen SIRO_<Methode>, sie dürfen keine PHP-Funktion überdecken.
     */
    public function testInstanceFunctionsDoNotCollideWithPHP(): void
    {
        foreach (self::moduleProvider() as [$Module]) {
            $Source = file_get_contents(__DIR__ . '/../' . $Module . '/module.php');
            preg_match_all('/public function (\w+)\(/', $Source, $Matches);
            foreach ($Matches[1] as $Method) {
                $Function = 'SIRO_' . $Method;
                if (function_exists($Function)) {
                    $this->assertFalse((new ReflectionFunction($Function))->isInternal(), $Function);
                }
            }
        }
        $this->addToAssertionCount(1);
    }

    /**
     * Jede Darstellung im Modulcode darf nur Parameter nutzen, welche die Darstellung für den Variablentyp kennt.
     */
    public function testPresentationsUseKnownParameters(): void
    {
        $Known = json_decode(file_get_contents(__DIR__ . '/presentations.json'), true);

        IPS\Kernel::reset();
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/../library.json');
        IPS\ModuleLoader::loadLibrary(__DIR__ . '/TestBridge/library.json');
        $Bridge = new BridgeSimulator();
        SIROTestBridge::$Responder = fn (string $Frame): string => $Bridge->Respond($Frame);
        $Io = IPS_CreateInstance(self::TestBridge);
        IPS_ApplyChanges($Io);
        $Splitter = IPS_CreateInstance(GUID::Splitter);
        IPS_ConnectInstance($Splitter, $Io);
        IPS_ApplyChanges($Splitter);
        $Blind = IPS_CreateInstance(GUID::RollerBlind);
        IPS_ConnectInstance($Blind, $Splitter);
        IPS_SetConfiguration($Blind, json_encode(['Address' => '001']));
        IPS_ApplyChanges($Blind);

        $Checked = 0;
        foreach ([$Splitter, $Blind] as $InstanceID) {
            foreach (IPS_GetChildrenIDs($InstanceID) as $VariableID) {
                $Variable = IPS_GetVariable($VariableID);
                $Ident = IPS_GetObject($VariableID)['ObjectIdent'];
                $Presentation = $Variable['VariablePresentation'];
                $this->assertArrayHasKey('PRESENTATION', $Presentation, $Ident . ' has no presentation');
                $this->assertArrayHasKey($Presentation['PRESENTATION'], $Known, $Ident);
                $Definition = $Known[$Presentation['PRESENTATION']];
                $Type = $Variable['VariableType'];
                $this->assertContains($Type, $Definition['types'], $Ident . ': variable type not supported');
                $Allowed = array_merge($Definition['parameters'], $Definition['parametersByType'][(string) $Type] ?? []);
                foreach (array_keys($Presentation) as $Parameter) {
                    if ($Parameter == 'PRESENTATION') {
                        continue;
                    }
                    $this->assertContains($Parameter, $Allowed, $Ident . ': ' . $Parameter);
                }
                if (isset($Presentation['OPTIONS'])) {
                    $this->assertIsString($Presentation['OPTIONS'], $Ident);
                    foreach (json_decode($Presentation['OPTIONS'], true) as $Option) {
                        $this->assertSame([], array_diff(array_keys($Option), $Definition['options']), $Ident);
                    }
                }
                $Checked++;
            }
        }
        // Firmware, Steuerung, Höhe, Neigung, Spannung
        $this->assertSame(7, $Checked);
    }

    private static function Locale(string $Module): array
    {
        return json_decode(file_get_contents(__DIR__ . '/../' . $Module . '/locale.json'), true)['translations']['de'];
    }
}
