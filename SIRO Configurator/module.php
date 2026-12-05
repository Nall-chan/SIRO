<?php

declare(strict_types=1);
/*
 * @addtogroup siro
 * @{
 *
 * @package       SIRO Configurator
 * @file          module.php
 * @author        Michael Tröger <nall4chan@gmail.com>
 * @copyright     2020-2026 Michael Tröger
 * @license       Custom Non-Commercial Share-Alike License (see LICENSE)
 * @version       1.50
 */
require_once __DIR__ . '/../libs/SIROClass.php';  // diverse Klassen

/**
 * SIROConfigurator liest die an der Bridge angelernten Geräte und legt die Geräte-Instanzen an.
 */
class SIROConfigurator extends IPSModuleStrict
{
    use \SIRO\DebugHelper;

    /** Empfangsfilter, der auf kein Paket passt: Der Konfigurator fragt nur an und empfängt keine Meldungen. */
    private const FilterNothing = '.*NOTHING.*';

    /**
     * Interne Funktion des SDK.
     */
    public function ApplyChanges(): void
    {
        parent::ApplyChanges();
        $this->SetReceiveDataFilter(self::FilterNothing);
    }

    /**
     * Interne Funktion des SDK.
     * Der Konfigurator wird mit einem vorhandenen oder neuen Splitter verbunden.
     */
    public function GetCompatibleParents(): string
    {
        return json_encode([
            'type'      => 'connect',
            'moduleIDs' => [\SIRO\GUID::Splitter]
        ]);
    }

    /**
     * Interne Funktion des SDK.
     * Sucht die Geräte der Bridge und gleicht sie mit den vorhandenen Instanzen ab.
     */
    public function GetConfigurationForm(): string
    {
        $Form = json_decode(file_get_contents(__DIR__ . '/form.json'), true);
        // Fremde Instanzen dürfen erst gelesen werden, wenn der Kernel bereit ist.
        if (($this->GetStatus() == IS_CREATING) || (IPS_GetKernelRunlevel() != KR_READY)) {
            return json_encode($Form);
        }
        $FoundDevices = [];
        if ($this->HasActiveParent()) {
            $FoundDevices = $this->GetDevicesFromBridge();
            $this->GetNamesFromBridge($FoundDevices);
        } else {
            $Form['actions'][1]['visible'] = true;
            $Form['actions'][1]['popup']['items'][0]['caption'] = 'Instance has no active parent.';
        }
        $this->SendDebug('Found Devices', $FoundDevices, 0);
        $Form['actions'][0]['values'] = $this->GetConfigValues($FoundDevices);
        return json_encode($Form);
    }

    /**
     * Interne Funktion des SDK.
     * Der Konfigurator verarbeitet keine Meldungen der Geräte.
     */
    public function ReceiveData(string $JSONString): string
    {
        return '';
    }

    /**
     * Erzeugt die Zeilen des Konfigurators aus den gefundenen Geräten und den vorhandenen Instanzen.
     *
     * @param array $FoundDevices Geräte der Bridge, je Eintrag ['Address' => string, 'Type' => string, 'Name' => string].
     */
    private function GetConfigValues(array $FoundDevices): array
    {
        // Instanzen des eigenen Splitters, Schlüssel ist die InstanzID, Wert die Geräteadresse.
        $InstanceIDList = [];
        $Splitter = IPS_GetInstance($this->InstanceID)['ConnectionID'];
        foreach (IPS_GetInstanceListByModuleID(\SIRO\GUID::RollerBlind) as $InstanceID) {
            // Geräte fremder Splitter überspringen
            if (IPS_GetInstance($InstanceID)['ConnectionID'] == $Splitter) {
                $InstanceIDList[$InstanceID] = IPS_GetProperty($InstanceID, \SIRO\Property::Address);
            }
        }
        $this->SendDebug('Known Instances', $InstanceIDList, 0);
        $Values = [];
        foreach ($FoundDevices as $Device) {
            $Value = [
                'instanceID' => 0,
                'Address'    => $Device['Address'],
                'Type'       => $Device['Type'],
                'name'       => $Device['Name'],
                'Location'   => '',
                'create'     => [
                    'moduleID'      => \SIRO\GUID::RollerBlind,
                    'configuration' => [\SIRO\Property::Address => $Device['Address']]
                ]
            ];
            $InstanceID = array_search($Device['Address'], $InstanceIDList, true);
            if ($InstanceID !== false) {
                $Value['instanceID'] = $InstanceID;
                $Value['name'] = IPS_GetName($InstanceID);
                $Value['Location'] = $this->GetLocation($InstanceID);
                unset($InstanceIDList[$InstanceID]);
            }
            $Values[] = $Value;
        }
        // Instanzen, deren Gerät die Bridge nicht (mehr) kennt, bleiben ohne create.
        foreach ($InstanceIDList as $InstanceID => $Address) {
            $Values[] = [
                'instanceID' => $InstanceID,
                'Address'    => $Address,
                'Type'       => '',
                'name'       => IPS_GetName($InstanceID),
                'Location'   => $this->GetLocation($InstanceID)
            ];
        }
        return $Values;
    }

    /**
     * Liefert den Pfad einer Instanz im Objektbaum ohne ihren eigenen Namen.
     */
    private function GetLocation(int $InstanceID): string
    {
        $Location = IPS_GetLocation($InstanceID);
        $Name = IPS_GetName($InstanceID);
        if (($Name != '') && str_ends_with($Location, $Name)) {
            $Location = substr($Location, 0, -strlen($Name));
        }
        return rtrim($Location, '\\');
    }

    /**
     * Fragt die Geräteliste der Bridge ab. Der Splitter führt die Suche aus und hält dabei den Bus belegt.
     *
     * @return array Gefundene Geräte, je Eintrag ['Address' => string, 'Type' => string].
     */
    private function GetDevicesFromBridge(): array
    {
        $Request = new \SIRO\DeviceFrame(\SIRO\DeviceCommand::Version, \SIRO\Protocol::BroadcastAddress, \SIRO\Protocol::Query, false);
        $this->SendDebug('Send', $Request, 0);
        [$Error, $Devices, $Bridge] = \SIRO\SendResult::DecodeSearch($this->SendDataToParent($Request->ToJSONStringForSplitter()));
        if ($Error != '') {
            $this->SendDebug('Search failed', $Error, 0);
            return [];
        }
        // Die Zusammenfassung zeigt die Adresse der Bridge des Splitters.
        $this->SetSummary($Bridge);
        return $Devices;
    }

    /**
     * Ergänzt die Geräte um den in der Bridge hinterlegten Namen.
     *
     * @param array $Devices Gefundene Geräte, wird um 'Name' erweitert.
     */
    private function GetNamesFromBridge(array &$Devices): void
    {
        foreach ($Devices as &$Device) {
            $Device['Name'] = '';
            $Request = new \SIRO\DeviceFrame(\SIRO\DeviceCommand::AliasName, $Device['Address'], \SIRO\Protocol::Query);
            $this->SendDebug('Send', $Request, 0);
            [$Error, $Response] = \SIRO\SendResult::Decode($this->SendDataToParent($Request->ToJSONStringForSplitter()));
            // Nur eine echte Antwort ist ein Name, Fehlermeldungen des Gerätes (z.B. offline) nicht.
            if (($Error != '') || ($Response === null) || ($Response->Command != \SIRO\DeviceCommand::AliasName)) {
                $this->SendDebug('No name', ($Error != '') ? $Error : $Response, 0);
                continue;
            }
            $this->SendDebug('Response', $Response, 0);
            $Device['Name'] = $Response->Data;
        }
    }
}
