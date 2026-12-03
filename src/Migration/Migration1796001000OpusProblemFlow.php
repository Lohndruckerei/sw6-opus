<?php

declare(strict_types=1);

namespace Lohndruckerei\Opus\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Migration\Traits\ImportTranslationsTrait;
use Shopware\Core\Migration\Traits\Translations;

/**
 * Vertrag 0.5: Flow-Vorlage „Problem melden“ – ein **inaktiver** Flow auf opus.step.blocked, der den Kundenservice
 * per E-Mail informiert, dazu der Mail-Template-Typ ld_opus_problem_reported mit Vorlage (de-DE, en-GB).
 *
 * Empfänger ist zunächst die Shop-E-Mail aus den Grundeinstellungen (Typ admin); vor dem Aktivieren im Flow Builder
 * auf die Adresse des Kundenservice ändern. Achtung: opus.step.blocked kommt auch beim Datentausch mit Proba; deshalb hängt
 * Migration1796001100OpusPositionStatus den Flow (inaktiv, unverändert) auf opus.step.problem_reported um (Vertrag 0.6).
 * Vorhandenes (Typ, Vorlage, Flow) bleibt unverändert, damit Anpassungen erhalten bleiben.
 */
class Migration1796001000OpusProblemFlow extends MigrationStep
{
    use ImportTranslationsTrait;

    public const TYPE = 'ld_opus_problem_reported';
    public const EVENT = 'opus.step.blocked';
    public const FLOW_NAME = 'Opus: Problem gemeldet → Kundenservice';

    private const SUBJECT_DE = 'Problem an „{{ opus.stationName }}“: {{ opus.jobNumber }} (Bestellung {{ order.orderNumber }})';
    private const SUBJECT_EN = 'Problem at “{{ opus.stationName }}”: {{ opus.jobNumber }} (order {{ order.orderNumber }})';

    private const HTML_DE = <<<'TWIG'
<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.5;color:#1a1a1a">
<p>In der Produktion wurde ein Problem gemeldet. Der Arbeitsschritt ist angehalten, bis es gelöst ist.</p>
<table cellpadding="4" cellspacing="0">
<tr><td><strong>Bestellung</strong></td><td>{{ order.orderNumber }}</td></tr>
<tr><td><strong>Job</strong></td><td>{{ opus.jobNumber }}{% if opus.lineItemLabel %} – {{ opus.lineItemLabel }}{% endif %}</td></tr>
<tr><td><strong>Station</strong></td><td>{{ opus.stationName }}</td></tr>
<tr><td><strong>Grund</strong></td><td>{{ opus.blockReason }}</td></tr>
{% if opus.note %}<tr><td><strong>Hinweis</strong></td><td>{{ opus.note }}</td></tr>{% endif %}
</table>
<p>Bitte prüfen, ob der Kunde informiert werden muss (z. B. bei Datenfehler oder Fehldruck).</p>
</div>
TWIG;

    private const PLAIN_DE = <<<'TWIG'
In der Produktion wurde ein Problem gemeldet. Der Arbeitsschritt ist angehalten, bis es gelöst ist.

Bestellung: {{ order.orderNumber }}
Job: {{ opus.jobNumber }}{% if opus.lineItemLabel %} – {{ opus.lineItemLabel }}{% endif %}
Station: {{ opus.stationName }}
Grund: {{ opus.blockReason }}
{% if opus.note %}Hinweis: {{ opus.note }}
{% endif %}
Bitte prüfen, ob der Kunde informiert werden muss (z. B. bei Datenfehler oder Fehldruck).
TWIG;

    private const HTML_EN = <<<'TWIG'
<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.5;color:#1a1a1a">
<p>A problem was reported in production. The work step is on hold until it is solved.</p>
<table cellpadding="4" cellspacing="0">
<tr><td><strong>Order</strong></td><td>{{ order.orderNumber }}</td></tr>
<tr><td><strong>Job</strong></td><td>{{ opus.jobNumber }}{% if opus.lineItemLabel %} – {{ opus.lineItemLabel }}{% endif %}</td></tr>
<tr><td><strong>Station</strong></td><td>{{ opus.stationName }}</td></tr>
<tr><td><strong>Reason</strong></td><td>{{ opus.blockReason }}</td></tr>
{% if opus.note %}<tr><td><strong>Note</strong></td><td>{{ opus.note }}</td></tr>{% endif %}
</table>
<p>Please check whether the customer needs to be informed (e.g. data error or misprint).</p>
</div>
TWIG;

    private const PLAIN_EN = <<<'TWIG'
A problem was reported in production. The work step is on hold until it is solved.

Order: {{ order.orderNumber }}
Job: {{ opus.jobNumber }}{% if opus.lineItemLabel %} – {{ opus.lineItemLabel }}{% endif %}
Station: {{ opus.stationName }}
Reason: {{ opus.blockReason }}
{% if opus.note %}Note: {{ opus.note }}
{% endif %}
Please check whether the customer needs to be informed (e.g. data error or misprint).
TWIG;

    public function getCreationTimestamp(): int
    {
        return 1796001000;
    }

    /**
     * Feste ID des mitgelieferten Flows (zum Wiederfinden, z. B. beim Deinstallieren).
     */
    public static function flowId(): string
    {
        return Uuid::fromStringToHex('ld_opus.flow.problem_reported');
    }

    public function update(Connection $connection): void
    {
        $now = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        [$typeId, $templateId] = $this->mailTemplate($connection, $now);

        $flowId = Uuid::fromHexToBytes(self::flowId());
        if ($connection->fetchOne('SELECT 1 FROM `flow` WHERE id = :id', ['id' => $flowId])) {
            return;
        }
        $connection->insert('flow', [
            'id' => $flowId,
            'name' => self::FLOW_NAME,
            'description' => 'Mitgeliefert von Opus (inaktiv). Informiert den Kundenservice, wenn an einer Station „Problem melden“ gedrückt wird. Vor dem Aktivieren den Empfänger auf die Adresse des Kundenservice ändern.',
            'event_name' => self::EVENT,
            'priority' => 1,
            'invalid' => 0,
            'active' => 0,
            'created_at' => $now,
        ]);
        $connection->insert('flow_sequence', [
            'id' => Uuid::fromHexToBytes(Uuid::fromStringToHex('ld_opus.flow.problem_reported.mail')),
            'flow_id' => $flowId,
            'action_name' => 'action.mail.send',
            'config' => json_encode([
                'recipient' => ['type' => 'admin', 'data' => []],
                'mailTemplateId' => Uuid::fromBytesToHex($templateId),
                'mailTemplateTypeId' => Uuid::fromBytesToHex($typeId),
                'documentTypeIds' => [],
            ], \JSON_THROW_ON_ERROR),
            'position' => 1,
            'display_group' => 1,
            'true_case' => 0,
            'created_at' => $now,
        ]);
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    /**
     * @return array{0: string, 1: string} Bytes von Typ und Vorlage (vorhandene werden wiederverwendet)
     */
    private function mailTemplate(Connection $connection, string $now): array
    {
        $typeId = $connection->fetchOne('SELECT id FROM mail_template_type WHERE technical_name = :name', ['name' => self::TYPE]);
        if (!\is_string($typeId)) {
            $typeId = Uuid::randomBytes();
            $connection->insert('mail_template_type', [
                'id' => $typeId,
                'technical_name' => self::TYPE,
                'available_entities' => json_encode(['order' => 'order', 'salesChannel' => 'sales_channel'], \JSON_THROW_ON_ERROR),
                'template_data' => json_encode([
                    'order' => ['orderNumber' => '10061'],
                    'salesChannel' => ['translated' => ['name' => 'Lohndruckerei']],
                    'opus' => [
                        'jobNumber' => '10061-1', 'lineItemLabel' => 'Folie 500 × 300 mm', 'stationName' => 'Laminieren',
                        'blockReason' => 'Material fehlt: Rolle leer', 'blockReasonCode' => 'material_missing', 'note' => 'Rolle leer',
                    ],
                ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE),
                'created_at' => $now,
            ]);
            $this->importTranslation('mail_template_type_translation', new Translations(
                ['mail_template_type_id' => $typeId, 'name' => 'Opus: Problem gemeldet'],
                ['mail_template_type_id' => $typeId, 'name' => 'Opus: Problem reported'],
            ), $connection);
        }

        $templateId = $connection->fetchOne('SELECT id FROM mail_template WHERE mail_template_type_id = :type ORDER BY system_default DESC, created_at LIMIT 1', ['type' => $typeId]);
        if (!\is_string($templateId)) {
            $templateId = Uuid::randomBytes();
            $connection->insert('mail_template', [
                'id' => $templateId,
                'mail_template_type_id' => $typeId,
                'system_default' => 1,
                'created_at' => $now,
            ]);
            $this->importTranslation('mail_template_translation', new Translations(
                [
                    'mail_template_id' => $templateId, 'sender_name' => '{{ salesChannel.translated.name }}', 'subject' => self::SUBJECT_DE,
                    'description' => 'Opus: Hinweis an den Kundenservice bei „Problem melden“', 'content_html' => self::HTML_DE, 'content_plain' => self::PLAIN_DE,
                ],
                [
                    'mail_template_id' => $templateId, 'sender_name' => '{{ salesChannel.translated.name }}', 'subject' => self::SUBJECT_EN,
                    'description' => 'Opus: notice to customer service on “report problem”', 'content_html' => self::HTML_EN, 'content_plain' => self::PLAIN_EN,
                ],
            ), $connection);
        }

        return [$typeId, $templateId];
    }
}
