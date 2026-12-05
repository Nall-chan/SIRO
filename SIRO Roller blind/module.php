<?php

declare(strict_types=1);
/*
 * @addtogroup siro
 * @{
 *
 * @package       SIRO Roller blind
 * @file          module.php
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2020-2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 * @version       1.50
 */
require_once __DIR__ . '/../libs/SIROClass.php';  // diverse Klassen
eval('declare(strict_types=1);namespace SIRORollerblind {?>' . file_get_contents(__DIR__ . '/../libs/helper/VariableProfileHelper.php') . '}');

/**
 * SIRORollerblind steuert einen Motor (Rollo, Jalousie) an einer SIRO Bridge.
 *
 * @method void UnregisterProfile(string $Name)
 */
class SIRORollerblind extends IPSModuleStrict
{
    use \SIRO\DebugHelper;
    use \SIRORollerblind\VariableProfileHelper;

    /** Werte der Variable Steuerung. */
    private const ControlOpen = 0;
    private const ControlStop = 2;
    private const ControlFavorite = 3;
    private const ControlClose = 4;

    /** Höhe: 0 % = offen, 100 % = geschlossen (Annahme, die Herstellerdoku nennt die Richtung nicht). */
    private const LevelPresentation = [
        'PRESENTATION'       => VARIABLE_PRESENTATION_SHUTTER,
        'USAGE_TYPE'         => 0,
        'OPEN_OUTSIDE_VALUE' => \SIRO\Protocol::MinLevel,
        'CLOSE_INSIDE_VALUE' => \SIRO\Protocol::MaxLevel
    ];

    /**
     * Neigung der Lamellen in Grad (0 bis 180), laut Herstellerdoku.
     * Annahme: 90 ist waagerecht, 0 und 180 sind die beiden geschlossenen Stellungen. Die Herstellerdoku nennt
     * die Drehrichtung nicht, die Zuordnung von 0 = außen und 180 = innen ist daher nicht belegt.
     */
    private const TiltPresentation = [
        'PRESENTATION'         => VARIABLE_PRESENTATION_SHUTTER,
        'USAGE_TYPE'           => 1,
        'OPEN_OUTSIDE_VALUE'   => \SIRO\Protocol::MinTilt,
        'CLOSE_INSIDE_VALUE'   => \SIRO\Protocol::MaxTilt,
        'MAX_ROTATION_OUTSIDE' => 90,
        'MAX_ROTATION_INSIDE'  => -90
    ];

    /** Profil älterer Versionen, wird entfernt sobald es keine Variable mehr nutzt. */
    private const LegacyTiltProfile = 'SIRO.Tilt';

    /** Spannung in Volt mit zwei Nachkommastellen (Vc01054 = 10,54 V). */
    private const VoltagePresentation = [
        'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
        'SUFFIX'       => ' V',
        'DIGITS'       => 2,
        'ICON'         => 'bolt'
    ];

    /** Typ und Firmware des Motors aus der Geräteliste der Bridge (z.B. U10) als Text. */
    private const FirmwarePresentation = [
        'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
        'ICON'         => 'microchip'
    ];

    /** Farbe für „nicht erreichbar“. */
    private const ColorError = 0xFF0000;

    /** Empfangsfilter, der auf kein Paket passt. */
    private const FilterNothing = '.*NOTHING.*';

    /**
     * Interne Funktion des SDK.
     */
    public function Create(): void
    {
        parent::Create();
        $this->RegisterPropertyString(\SIRO\Property::Address, \SIRO\Protocol::BroadcastAddress);
        // Einweg-Motoren kennen nur Auf/Stopp/Zu. Die Bridge meldet die Bauart nicht, daher stellt der Nutzer sie ein.
        $this->RegisterPropertyBoolean(\SIRO\Property::PositionFeedback, true);
        $this->RegisterPropertyBoolean(\SIRO\Property::Tilt, true);
    }

    /**
     * Interne Funktion des SDK.
     */
    public function ApplyChanges(): void
    {
        parent::ApplyChanges();
        $this->RegisterVariableInteger(\SIRO\Variables::Control, $this->Translate('Control'), $this->GetControlPresentation(), 1);
        $this->EnableAction(\SIRO\Variables::Control);
        // Höhe, Neigung und Spannung gibt es nur bei Motoren mit Rückmeldung; abgewählte Variablen werden entfernt.
        if ($this->HasPositionFeedback()) {
            $this->RegisterVariableInteger(\SIRO\Variables::Level, $this->Translate('Level'), self::LevelPresentation, 2);
            $this->EnableAction(\SIRO\Variables::Level);
            $this->RegisterVariableFloat(\SIRO\Variables::Power, $this->Translate('Voltage'), self::VoltagePresentation, 4);
            $this->RegisterVariableBoolean(\SIRO\Variables::Reachable, $this->Translate('Reachable'), $this->GetReachablePresentation(), 6);
        } else {
            $this->UnregisterVariable(\SIRO\Variables::Level);
            $this->UnregisterVariable(\SIRO\Variables::Power);
            $this->UnregisterVariable(\SIRO\Variables::Reachable);
        }
        if ($this->HasTilt()) {
            $this->RegisterVariableInteger(\SIRO\Variables::Tilt, $this->Translate('Tilt'), self::TiltPresentation, 3);
            $this->EnableAction(\SIRO\Variables::Tilt);
        } else {
            $this->UnregisterVariable(\SIRO\Variables::Tilt);
        }
        $this->RegisterVariableString(\SIRO\Variables::Firmware, $this->Translate('Firmware'), self::FirmwarePresentation, 5);
        // Bleibt bestehen, solange andere Variablen (auch die des Nutzers) das Profil verwenden.
        $this->UnregisterProfile(self::LegacyTiltProfile);

        $Address = $this->ReadPropertyString(\SIRO\Property::Address);
        $this->SetSummary($Address);
        if (!$this->IsValidAddress($Address)) {
            $this->SetReceiveDataFilter(self::FilterNothing);
            $this->SetStatus(IS_INACTIVE);
            return;
        }
        // Der Filter muss auch vor dem Start des Kernels gesetzt werden, ApplyChanges läuft danach nicht erneut.
        $Filter = '.*"DeviceAddress":"' . preg_quote($Address) . '".*';
        $this->SetReceiveDataFilter($Filter);
        $this->SendDebug('Filter', $Filter, 0);
        $this->SetStatus(IS_ACTIVE);
        if (IPS_GetKernelRunlevel() != KR_READY) {
            return;
        }
        if ($this->HasActiveParent() && $this->HasPositionFeedback()) {
            $this->RequestState();
        }
    }

    /**
     * Interne Funktion des SDK.
     * Geräte werden mit einem vorhandenen oder neuen Splitter verbunden.
     */
    public function GetCompatibleParents(): string
    {
        return json_encode([
            'type'      => 'connect',
            'moduleIDs' => [\SIRO\GUID::Splitter]
        ]);
    }

    /**
     * Liest Position und Spannung vom Gerät.
     *
     * @return bool true wenn die Position gelesen wurde.
     */
    public function RequestState(): bool
    {
        if (!$this->CheckPositionFeedback()) {
            return false;
        }
        $Response = $this->SendData(\SIRO\DeviceCommand::ReportState, \SIRO\Protocol::Query);
        if ($Response === null) {
            return false;
        }
        if (!$this->DecodePosition($Response->Data)) {
            echo $this->Translate('Invalid response from device.') . PHP_EOL;
            return false;
        }
        // Nicht jeder Motor liefert eine Spannung, Fehler erscheinen nur im Debug.
        $this->RequestPower();
        return true;
    }

    /**
     * Fährt das Rollo auf.
     */
    public function Open(): bool
    {
        if ($this->SendData(\SIRO\DeviceCommand::Open) === null) {
            return false;
        }
        $this->SetValue(\SIRO\Variables::Control, self::ControlOpen);
        return true;
    }

    /**
     * Fährt das Rollo zu.
     */
    public function Close(): bool
    {
        if ($this->SendData(\SIRO\DeviceCommand::Close) === null) {
            return false;
        }
        $this->SetValue(\SIRO\Variables::Control, self::ControlClose);
        return true;
    }

    /**
     * Stoppt die Fahrt.
     */
    public function Stop(): bool
    {
        if ($this->SendData(\SIRO\DeviceCommand::Stop) === null) {
            return false;
        }
        $this->SetValue(\SIRO\Variables::Control, self::ControlStop);
        return true;
    }

    /**
     * Fährt auf die am Motor gespeicherte dritte Position (Favorit).
     */
    public function MoveToFavorite(): bool
    {
        if ($this->SendData(\SIRO\DeviceCommand::ThirdPosition, \SIRO\Protocol::ThirdPosition) === null) {
            return false;
        }
        $this->SetValue(\SIRO\Variables::Control, self::ControlFavorite);
        return true;
    }

    /**
     * Fährt auf eine Höhe.
     *
     * @param int $Value Höhe in Prozent, 0 bis 100.
     */
    public function Move(int $Value): bool
    {
        if (!$this->CheckPositionFeedback() || !$this->CheckLevel($Value)) {
            return false;
        }
        $Response = $this->SendData(\SIRO\DeviceCommand::Lift, \SIRO\Payload::Number($Value));
        if ($Response === null) {
            return false;
        }
        $this->DecodePosition($Response->Data);
        return true;
    }

    /**
     * Stellt die Neigung der Lamellen.
     *
     * @param int $Value Neigung in Grad, 0 bis 180.
     */
    public function Tilt(int $Value): bool
    {
        if (!$this->CheckTiltFunction() || !$this->CheckTilt($Value)) {
            return false;
        }
        $Response = $this->SendData(\SIRO\DeviceCommand::Tilt, \SIRO\Payload::Number($Value));
        if ($Response === null) {
            return false;
        }
        // Die Antwort enthält nur die Neigung (b070 -> 070).
        if (preg_match('/^\d{3}$/', $Response->Data) === 1) {
            $this->SetValue(\SIRO\Variables::Tilt, (int) $Response->Data);
        }
        return true;
    }

    /**
     * Fährt auf eine Höhe und stellt die Neigung.
     *
     * @param int $Level Höhe in Prozent, 0 bis 100.
     * @param int $Tilt  Neigung in Grad, 0 bis 180.
     */
    public function MoveTilt(int $Level, int $Tilt): bool
    {
        if (!$this->CheckTiltFunction() || !$this->CheckLevel($Level) || !$this->CheckTilt($Tilt)) {
            return false;
        }
        $Response = $this->SendData(
            \SIRO\DeviceCommand::Lift,
            \SIRO\Payload::Number($Level) . \SIRO\DeviceCommand::Tilt . \SIRO\Payload::Number($Tilt)
        );
        if ($Response === null) {
            return false;
        }
        $this->DecodePosition($Response->Data);
        return true;
    }

    /**
     * Interne Funktion des SDK.
     * Verarbeitet die Bedienung der Statusvariablen.
     */
    public function RequestAction(string $Ident, mixed $Value): void
    {
        switch ($Ident) {
            case \SIRO\Variables::Level:
                $this->Move((int) $Value);
                return;
            case \SIRO\Variables::Tilt:
                $this->Tilt((int) $Value);
                return;
            case \SIRO\Variables::Control:
                switch ((int) $Value) {
                    case self::ControlOpen:
                        $this->Open();
                        return;
                    case self::ControlStop:
                        $this->Stop();
                        return;
                    case self::ControlClose:
                        $this->Close();
                        return;
                    case self::ControlFavorite:
                        $this->MoveToFavorite();
                        return;
                }
                echo $this->Translate('Invalid value') . PHP_EOL;
                return;
            case \SIRO\Action::RequestPower:
                // Entkoppelter Aufruf nach einer Statusmeldung des Gerätes.
                $this->RequestPower();
                return;
        }
        echo $this->Translate('Invalid ident') . PHP_EOL;
    }

    /**
     * Interne Funktion des SDK.
     * Verarbeitet die Statusmeldungen des Gerätes.
     */
    public function ReceiveData(string $JSONString): string
    {
        $DeviceFrame = \SIRO\DeviceFrame::FromArray(json_decode($JSONString, true));
        if ($DeviceFrame === null) {
            return '';
        }
        $this->SendDebug('Event', $DeviceFrame, 0);
        if ($DeviceFrame->Command == \SIRO\DeviceCommand::Version) {
            // Eintrag der Geräteliste, welche der Splitter nach dem Verbinden und der Konfigurator abfragen.
            $this->SetValue(\SIRO\Variables::Firmware, $DeviceFrame->Data);
            return '';
        }
        if (($DeviceFrame->Command != \SIRO\DeviceCommand::ReportState) || !$this->HasPositionFeedback()) {
            return '';
        }
        if ($this->DecodePosition($DeviceFrame->Data)) {
            // Der Motor meldet seine Position, wenn er steht.
            $this->SetValue(\SIRO\Variables::Control, self::ControlStop);
            $this->SetValue(\SIRO\Variables::Reachable, true);
            // Die Spannung nicht hier abfragen: Der Splitter wartet noch auf das Ende dieses Aufrufs.
            $this->RegisterOnceTimer(
                \SIRO\Action::RequestPower,
                'IPS_RequestAction(' . $this->InstanceID . ',"' . \SIRO\Action::RequestPower . '",true);'
            );
        }
        return '';
    }

    /**
     * Liefert die Darstellung der Variable Steuerung (Aufzählung mit übersetzten Beschriftungen).
     */
    private function GetControlPresentation(): array
    {
        $Options = [];
        // Beschriftung und Symbol (Font Awesome) je Wert.
        $Captions = [
            self::ControlOpen     => ['Open', 'arrow-up'],
            self::ControlStop     => ['Stop', 'stop'],
            self::ControlFavorite => ['Favorite', 'star'],
            self::ControlClose    => ['Close', 'arrow-down']
        ];
        foreach ($Captions as $Value => [$Caption, $Icon]) {
            $Options[] = [
                'Value'      => $Value,
                'Caption'    => $this->Translate($Caption),
                'IconActive' => true,
                'IconValue'  => $Icon,
                'Color'      => -1
            ];
        }
        return [
            'PRESENTATION' => VARIABLE_PRESENTATION_ENUMERATION,
            'OPTIONS'      => json_encode($Options)
        ];
    }

    /**
     * Liefert die Darstellung der Variable Erreichbar (Wertanzeige, „Nein“ in Rot).
     */
    private function GetReachablePresentation(): array
    {
        $Options = [];
        foreach ([true => 'Yes', false => 'No'] as $Value => $Caption) {
            $Options[] = [
                'Value'              => (bool) $Value,
                'Caption'            => $this->Translate($Caption),
                'IconActive'         => false,
                'IconValue'          => '',
                'ColorActive'        => !$Value,
                'ColorValue'         => $Value ? -1 : self::ColorError,
                'ContentColorActive' => false,
                'ContentColorValue'  => -1
            ];
        }
        return [
            'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
            'ICON'         => 'wifi',
            'OPTIONS'      => json_encode($Options)
        ];
    }

    /**
     * Liefert true wenn der Motor seine Position meldet und auf eine Höhe fahren kann (kein Einweg-Motor).
     */
    private function HasPositionFeedback(): bool
    {
        return $this->ReadPropertyBoolean(\SIRO\Property::PositionFeedback);
    }

    /**
     * Liefert true wenn der Motor Lamellen stellen kann.
     */
    private function HasTilt(): bool
    {
        return $this->HasPositionFeedback() && $this->ReadPropertyBoolean(\SIRO\Property::Tilt);
    }

    /**
     * Meldet einen Fehler, wenn der Motor als Einweg-Motor eingestellt ist.
     */
    private function CheckPositionFeedback(): bool
    {
        if (!$this->HasPositionFeedback()) {
            echo $this->Translate('Not available: The motor is configured without position feedback.') . PHP_EOL;
            return false;
        }
        return true;
    }

    /**
     * Meldet einen Fehler, wenn der Motor ohne Lamellen eingestellt ist.
     */
    private function CheckTiltFunction(): bool
    {
        if (!$this->CheckPositionFeedback()) {
            return false;
        }
        if (!$this->HasTilt()) {
            echo $this->Translate('Not available: The motor is configured without slats.') . PHP_EOL;
            return false;
        }
        return true;
    }

    /**
     * Prüft ob eine Geräteadresse konfiguriert ist.
     */
    private function IsValidAddress(string $Address): bool
    {
        return (preg_match('/^[0-9A-Za-z]{3}$/', $Address) === 1) && ($Address != \SIRO\Protocol::BroadcastAddress);
    }

    /**
     * Prüft die Höhe und meldet einen ungültigen Wert.
     */
    private function CheckLevel(int $Value): bool
    {
        if (($Value < \SIRO\Protocol::MinLevel) || ($Value > \SIRO\Protocol::MaxLevel)) {
            echo $this->Translate('Level must be between 0 and 100.') . PHP_EOL;
            return false;
        }
        return true;
    }

    /**
     * Prüft die Neigung und meldet einen ungültigen Wert.
     */
    private function CheckTilt(int $Value): bool
    {
        if (($Value < \SIRO\Protocol::MinTilt) || ($Value > \SIRO\Protocol::MaxTilt)) {
            echo $this->Translate('Tilt must be between 0 and 180.') . PHP_EOL;
            return false;
        }
        return true;
    }

    /**
     * Sendet ein Kommando an das Gerät und liefert dessen Antwort.
     *
     * @param string $Command Kommando.
     * @param string $Data    Nutzdaten.
     * @param bool   $Silent  true wenn Fehler nur im Debug erscheinen sollen (optionale Abfragen).
     *
     * @return \SIRO\DeviceFrame|null Antwort des Gerätes, null im Fehlerfall.
     */
    private function SendData(string $Command, string $Data = '', bool $Silent = false): ?\SIRO\DeviceFrame
    {
        $Address = $this->ReadPropertyString(\SIRO\Property::Address);
        $Error = '';
        $Response = null;
        if (!$this->IsValidAddress($Address)) {
            $Error = 'No address configured.';
        } elseif (!$this->HasActiveParent()) {
            $Error = 'Instance has no active parent.';
        } else {
            $Request = new \SIRO\DeviceFrame($Command, $Address, $Data);
            $this->SendDebug('Send', $Request, 0);
            [$Error, $Response] = \SIRO\SendResult::Decode($this->SendDataToParent($Request->ToJSONStringForSplitter()));
            if ($Error == '') {
                if ($Response === null) {
                    $Error = \SIRO\SendError::Timeout;
                } elseif ($Response->Command == \SIRO\DeviceCommand::Error) {
                    $Error = \SIRO\DeviceError::ToString($Response->Data);
                }
            }
            if ($this->HasPositionFeedback()) {
                // Erreichbar ist der Motor, wenn er selbst geantwortet hat (auch mit einem anderen Fehler).
                if (($Error == \SIRO\SendError::Timeout) || ($Error == \SIRO\DeviceError::ToString(\SIRO\DeviceError::Offline))) {
                    $this->SetValue(\SIRO\Variables::Reachable, false);
                } elseif ($Response !== null) {
                    $this->SetValue(\SIRO\Variables::Reachable, true);
                }
            }
        }
        if ($Error != '') {
            $this->SendDebug('ERROR', $Error, 0);
            if (!$Silent) {
                echo $this->Translate($Error) . PHP_EOL;
            }
            return null;
        }
        $this->SendDebug('Response', $Response, 0);
        return $Response;
    }

    /**
     * Schreibt Höhe und Neigung aus den Daten einer Statusmeldung in die Statusvariablen.
     *
     * @return bool false wenn die Daten ungültig sind.
     */
    private function DecodePosition(string $Data): bool
    {
        $Position = \SIRO\Payload::Position($Data);
        if ($Position === null) {
            $this->SendDebug('Invalid position', $Data, 0);
            return false;
        }
        $this->SetValue(\SIRO\Variables::Level, $Position['Level']);
        if (($Position['Tilt'] !== null) && $this->HasTilt()) {
            $this->SetValue(\SIRO\Variables::Tilt, $Position['Tilt']);
        }
        return true;
    }

    /**
     * Liest die Spannung vom Gerät. Fehler erscheinen nur im Debug.
     */
    private function RequestPower(): bool
    {
        if (!$this->HasPositionFeedback()) {
            return false;
        }
        $Response = $this->SendData(\SIRO\DeviceCommand::Power, 'Vc' . \SIRO\Protocol::Query, true);
        if ($Response === null) {
            return false;
        }
        $Voltage = \SIRO\Payload::Voltage($Response->Data);
        if ($Voltage === null) {
            $this->SendDebug('Invalid voltage', $Response->Data, 0);
            return false;
        }
        $this->SetValue(\SIRO\Variables::Power, $Voltage);
        return true;
    }
}
