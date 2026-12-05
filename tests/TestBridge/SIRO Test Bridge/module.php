<?php

declare(strict_types=1);

/**
 * IO-Instanz für Unit-Tests: Beantwortet gesendete Pakete sofort über einen Simulator der Bridge.
 * So liegt die Antwort schon vor, wenn der Splitter nach dem Senden auf sie wartet.
 */
class SIROTestBridge extends IPSModuleStrict
{
    /** @var string[] Alle gesendeten Pakete im Klartext. */
    public static array $Sent = [];

    /** @var \Closure|null Erzeugt aus einem gesendeten Paket die Antwort der Bridge (leer = keine Antwort). */
    public static ?\Closure $Responder = null;

    public function ApplyChanges(): void
    {
        parent::ApplyChanges();
        $this->SetStatus(IS_ACTIVE);
    }

    public function ForwardData(string $JSONString): string
    {
        $Frame = hex2bin(json_decode($JSONString, true)['Buffer']);
        self::$Sent[] = $Frame;
        if (self::$Responder !== null) {
            $Reply = (self::$Responder)($Frame);
            if ($Reply != '') {
                $this->Push($Reply);
            }
        }
        return '';
    }

    /**
     * Setzt den Status der IO-Instanz, z.B. um eine geschlossene Schnittstelle nachzustellen.
     */
    public function SetStatusForTest(int $Status): void
    {
        $this->SetStatus($Status);
    }

    /**
     * Sendet Daten der Bridge an den Splitter.
     */
    public function Push(string $Data): void
    {
        $this->SendDataToChildren(json_encode([
            'DataID' => '{018EF6B5-AB94-40C6-AA53-46943E824ACF}',
            'Buffer' => bin2hex($Data)
        ]));
    }
}
