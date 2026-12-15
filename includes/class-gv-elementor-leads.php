
<?php

if (!defined('ABSPATH')) {
    exit;
}

class GV_Elementor_Leads
{
    private const FORM_GENERAL = 'gv-lead-general';
    private const FORM_BONO = 'gv-bono-dolares-dic26';

    public function __construct()
    {
        add_action(
            'elementor_pro/forms/new_record',
            [$this, 'handle_submission'],
            10,
            2
        );
    }

    public function handle_submission($record, $ajax_handler): void
    {
        $form_name = $record->get_form_settings('form_name');

        // Aceptar únicamente los formularios autorizados.
        $allowed_forms = [
            self::FORM_GENERAL,
            self::FORM_BONO,
        ];

        if (!in_array($form_name, $allowed_forms, true)) {
            return;
        }

        $is_bono = ($form_name === self::FORM_BONO);

        $fields = $record->get('fields');

        $name = sanitize_text_field(
            $this->get_field_value($fields, 'name')
        );

        $phone = sanitize_text_field(
            $this->get_field_value($fields, 'phone')
        );

        $email = sanitize_email(
            $this->get_field_value($fields, 'email')
        );

        $document_number = sanitize_text_field(
            $this->get_field_value($fields, 'document_number')
        );

        $district = sanitize_text_field(
            $this->get_field_value($fields, 'district')
        );

        $property_type = sanitize_text_field(
            $this->get_field_value($fields, 'property_type')
        );

        $preferred_call_time = sanitize_text_field(
            $this->get_field_value($fields, 'preferred_call_time')
        );

        $message = sanitize_textarea_field(
            $this->get_field_value($fields, 'message')
        );

        // Verificar consentimientos.
        $privacy_accepted = $this->is_accepted(
            $this->get_field_value($fields, 'privacy_policy')
        );

        $terms_accepted = $this->is_accepted(
            $this->get_field_value($fields, 'terms_and_conditions')
        );

        if (!$privacy_accepted || !$terms_accepted) {
            error_log(
                '[GV Leads] Formulario rechazado: faltan consentimientos.'
            );
            return;
        }

        if (empty($name) || (empty($phone) && empty($email))) {
            error_log(
                '[GV Leads] Formulario rechazado: faltan datos de contacto.'
            );
            return;
        }

        // Respuestas adicionales.
        $answers = [];

        if ($district !== '') {
            $answers['district'] = $district;
        }

        if ($preferred_call_time !== '') {
            $answers['preferred_call_time'] = $preferred_call_time;
        }

        if ($message !== '') {
            $answers['message'] = $message;
        }

        // Identificar la campaña sin alterar los campos comerciales.
        if ($is_bono) {
            $answers['campaign'] = 'bono_dolares_dic26';
        }

        $contact = [
            'name' => $name,
            'phone' => $phone ?: null,
            'email' => $email ?: null,
        ];

        // DNI opcional.
        if ($document_number !== '') {
            $contact['document_type'] = 'DNI';
            $contact['document_number'] = $document_number;
        }

        $landing_page = '';

        if (!empty($_SERVER['HTTP_REFERER'])) {
            $landing_page = esc_url_raw(
                wp_unslash($_SERVER['HTTP_REFERER'])
            );
        }

        $utm = [];

        foreach ([
            'utm_source',
            'utm_medium',
            'utm_campaign',
            'utm_term',
            'utm_content',
        ] as $utm_key) {
            if (isset($_GET[$utm_key])) {
                $utm[$utm_key] = sanitize_text_field(
                    wp_unslash($_GET[$utm_key])
                );
            }
        }

        $payload = [
            'contact' => $contact,

            'submission' => [
                'source' => 'website',
                'form_id' => $form_name,
                'intent' => $is_bono
                    ? 'campaign_inquiry'
                    : 'general_inquiry',
                'project_code' => null,
                'property_type' => $property_type ?: null,
                'roles' => [],
                'answers' => $answers,
                'landing_page' => $landing_page ?: null,
                'utm' => $utm ?: null,
            ],

            'consent' => [
                'privacy_policy' => true,
                'terms_and_conditions' => true,
            ],
        ];

        $response = wp_remote_post(
            'https://api.gyvinmobiliaria.com/api/leads',
            [
                'method' => 'POST',
                'timeout' => 20,
                'headers' => [
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                ],
                'body' => wp_json_encode($payload),
            ]
        );

        if (is_wp_error($response)) {
            error_log(
                '[GV Leads] Error de conexión con API: '
                . $response->get_error_message()
            );
            return;
        }

        $status_code = wp_remote_retrieve_response_code($response);

        if ($status_code < 200 || $status_code >= 300) {
            error_log(
                '[GV Leads] API respondió con HTTP '
                . $status_code
            );
            return;
        }

        error_log(
            '[GV Leads] Formulario '
            . $form_name
            . ' enviado correctamente. HTTP '
            . $status_code
        );
    }

    private function get_field_value(array $fields, string $field_id): string
    {
        if (!isset($fields[$field_id])) {
            return '';
        }

        $value = $fields[$field_id]['value'] ?? '';

        if (is_array($value)) {
            $value = implode(', ', array_filter($value, 'is_scalar'));
        }

        return is_scalar($value) ? trim((string) $value) : '';
    }

    private function is_accepted($value): bool
    {
        if (is_array($value)) {
            return !empty($value);
        }

        if (!is_scalar($value)) {
            return false;
        }

        $value = strtolower(trim((string) $value));

        return !in_array(
            $value,
            ['', '0', 'false', 'no', 'off', 'null'],
            true
        );
    }
}

new GV_Elementor_Leads();
