[![SDK](https://img.shields.io/badge/Symcon-PHPModul-red.svg)](https://www.symcon.de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/)
[![Module Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FSIRO%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.version&label=Modul%20Version&color=blue)](https://community.symcon.de/t/modul-siro-rollos-mit-connector-si7002/133580)
[![Symcon Version](https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2FNall-chan%2FSIRO%2Frefs%2Fheads%2Fmaster%2Flibrary.json&query=%24.compatibility.version&suffix=%3E&label=Symcon%20Version&color=green)](https://www.symcon.de/de/service/dokumentation/installation/migrationen/v81-v90-q1-2026/)  
[![License](https://img.shields.io/badge/License-Custom--NC--SA-green.svg)](#10-lizenz)
[![Check Style](https://github.com/Nall-chan/SIRO/workflows/Check%20Style/badge.svg)](https://github.com/Nall-chan/SIRO/actions)
[![Run Tests](https://github.com/Nall-chan/SIRO/workflows/Run%20Tests/badge.svg)](https://github.com/Nall-chan/SIRO/actions)  
[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](#2-spenden)
[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](#2-spenden)  

# SIRO Konfigurator <!-- omit in toc -->

Liest die an der SIRO Connector Bridge angelernten Motoren und legt die Rollo-Instanzen in Symcon an.

## Inhaltsverzeichnis <!-- omit in toc -->

- [1. Funktionsumfang](#1-funktionsumfang)
- [2. Voraussetzungen](#2-voraussetzungen)
- [3. Software-Installation](#3-software-installation)
- [4. Einrichten der Instanzen in IP-Symcon](#4-einrichten-der-instanzen-in-ip-symcon)
- [5. Statusvariablen](#5-statusvariablen)
- [6. Visualisierung](#6-visualisierung)
- [7. PHP-Befehlsreferenz](#7-php-befehlsreferenz)
- [8. Aktionen](#8-aktionen)
- [9. Anhang](#9-anhang)
  - [1. Changelog](#1-changelog)
  - [2. Spenden](#2-spenden)
- [10. Lizenz](#10-lizenz)

## 1. Funktionsumfang

- Liest beim Öffnen die Geräteliste der Bridge mit Adresse, Firmware und dem in der Bridge hinterlegten Namen.
- Gleicht die Liste mit den vorhandenen Instanzen in Symcon ab.
- Legt Instanzen des Moduls [SIRO Rollo](../SIRO%20Roller%20blind/README.md) an.

## 2. Voraussetzungen

- Symcon ab Version 9.0
- Eine verbundene Instanz des [SIRO Splitter](../SIRO%20Splitter/README.md)
- In der Connector-App an der Bridge angelernte Motoren

## 3. Software-Installation

Dieses Modul ist Bestandteil der [SIRO Smart Rollos Library](../README.md#3-software-installation).

## 4. Einrichten der Instanzen in IP-Symcon

Unter `Instanz hinzufügen` ist das Modul unter dem Hersteller `SIRO` oder über den Schnellfilter zu finden. Symcon legt dabei den [SIRO Splitter](../SIRO%20Splitter/README.md) und dessen serielle Schnittstelle mit an, sofern noch keine vorhanden sind.

![Instanz hinzufügen](../imgs/create.png)

Der Konfigurator hat keine eigenen Einstellungen. Solange der Splitter nicht mit der Bridge verbunden ist, erscheint ein Hinweis und es wird nicht gesucht.

![Konfiguration](imgs/config.png)

| Spalte   | Bedeutung                                                                                           |
| -------- | --------------------------------------------------------------------------------------------------- |
| Adresse  | Adresse des Motors an der Bridge                                                                    |
| Firmware | Typ und Version des Motors laut Bridge, z. B. `U10`                                                  |
| Name     | Name der Instanz in Symcon; bei noch nicht angelegten Motoren der in der Bridge hinterlegte Name     |
| Ort      | Position der Instanz im Objektbaum                                                                  |

Rot dargestellte Zeilen sind Instanzen in Symcon, deren Motor die Bridge nicht (mehr) kennt.

Neu angelegte Instanzen gehen von einem Motor mit Positionsrückmeldung und Lamellen aus. Bei anderen Motoren sind die beiden Optionen in der [Instanz des Rollos](../SIRO%20Roller%20blind/README.md#4-einrichten-der-instanzen-in-ip-symcon) abzuwählen.

## 5. Statusvariablen

Dieses Modul hat keine Statusvariablen. Die Zusammenfassung der Instanz zeigt die Adresse der Bridge.

## 6. Visualisierung

Dieses Modul ist nicht für die Visualisierung vorgesehen.

## 7. PHP-Befehlsreferenz

Dieses Modul stellt keine Instanz-Funktionen bereit.

## 8. Aktionen

Dieses Modul hat keine Aktionen.

## 9. Anhang

### 1. Changelog

[Changelog der Library](../README.md#2-changelog)

### 2. Spenden

Schenkungen als Unterstützung für den Autor werden hier akzeptiert:

[![PayPal.Me](https://img.shields.io/badge/PayPal-Me-lightblue.svg)](https://paypal.me/Nall4chan)

[![Wunschliste](https://img.shields.io/badge/Wunschliste-Amazon-ff69fb.svg)](https://www.amazon.de/hz/wishlist/ls/YU4AI9AQT9F?ref_=wl_share)

## 10. Lizenz

[Custom NC-SA](../LICENSE)
