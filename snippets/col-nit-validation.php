<?php
/**
 * Colombian NIT validation for Gravity Forms.
 *
 * Spec: "ID validation specs - Merchants" (COL row), docs/ID-validation-specs-Merchants.csv
 *  - 8-10 digits, a mandatory hyphen and exactly 1 verification digit (^\d{8,10}-\d$).
 *  - Thousands dots are optional display separators (999.999.999-9) and are ignored.
 *  - The verification digit is calculated with modulo 11 (DIAN).
 *
 * Applied to the BBVA COL partner sign-up form (202), field 14 (NIT):
 *  - placeholder from the spec,
 *  - live feedback in the browser ("El formato del NIT es válido" / error),
 *  - final server-side validation on submit (JS can be bypassed).
 */

if ( ! function_exists( 'druo_col_nit_validated_fields' ) ) {
    /**
     * Fields that must contain a valid NIT.
     *
     * @return array<int, int> Form id => field id.
     */
    function druo_col_nit_validated_fields() {
        return [
            202 => 14,
        ];
    }
}

if ( ! function_exists( 'druo_col_nit_form_languages' ) ) {
    /**
     * Forms written in a single language, whatever WPML says about the page
     * (the BBVA COL page is registered as "en" but its content is Spanish).
     *
     * @return array<int, string> Form id => language code.
     */
    function druo_col_nit_form_languages() {
        return [
            202 => 'es',
        ];
    }
}

if ( ! function_exists( 'druo_col_nit_is_spanish' ) ) {
    /**
     * Whether the form is shown in Spanish (fixed per form, else WPML code / locale).
     *
     * @param int $form_id
     *
     * @return bool
     */
    function druo_col_nit_is_spanish( $form_id ) {
        $fixed = druo_col_nit_form_languages();
        if ( isset( $fixed[ (int) $form_id ] ) ) {
            return 'es' === $fixed[ (int) $form_id ];
        }

        $lang = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
        if ( defined( 'ICL_LANGUAGE_CODE' ) && ICL_LANGUAGE_CODE ) {
            $lang = ICL_LANGUAGE_CODE;
        }

        return 0 === strpos( strtolower( (string) $lang ), 'es' );
    }
}

if ( ! function_exists( 'druo_col_nit_messages' ) ) {
    /**
     * Texts in the language of the current page (EN / ES).
     *
     * The example NIT is a real one (Bancolombia), not the spec's "900373913-8",
     * which does not pass the modulo-11 check.
     *
     * @param int $form_id
     *
     * @return array<string, string>
     */
    function druo_col_nit_messages( $form_id ) {
        if ( druo_col_nit_is_spanish( $form_id ) ) {
            return [
                'format'  => 'Ingresa un NIT válido (de 8 a 10 dígitos, un guion y 1 dígito de verificación, p. ej. 890903938-8).',
                'check'   => 'El dígito de verificación del NIT es incorrecto.',
                'success' => 'El formato del NIT es válido',
            ];
        }

        return [
            'format'  => 'Please enter a valid NIT (8-10 digits, a hyphen and 1 check digit, e.g. 890903938-8).',
            'check'   => 'The NIT verification digit is incorrect.',
            'success' => 'NIT format is valid',
        ];
    }
}

if ( ! function_exists( 'druo_col_nit_check_digit' ) ) {
    /**
     * Modulo-11 verification digit (DIAN weights, right to left).
     *
     * @param string $digits Numeric part of the NIT, without the verification digit.
     * @param int    $check  Verification digit entered by the user.
     *
     * @return bool
     */
    function druo_col_nit_check_digit( $digits, $check ) {
        $weights = [ 3, 7, 13, 17, 19, 23, 29, 37, 41, 43 ];
        $sum     = 0;
        foreach ( array_reverse( str_split( $digits ) ) as $i => $digit ) {
            if ( ! isset( $weights[ $i ] ) ) {
                return false;
            }
            $sum += (int) $digit * $weights[ $i ];
        }
        $mod      = $sum % 11;
        $expected = $mod >= 2 ? 11 - $mod : $mod;

        return $expected === (int) $check;
    }
}

if ( ! function_exists( 'druo_col_nit_check' ) ) {
    /**
     * Validate a NIT.
     *
     * @param string $value Raw value as typed (dots optional).
     *
     * @return string Empty string when valid, otherwise 'format' or 'check'.
     */
    function druo_col_nit_check( $value ) {
        $value = str_replace( '.', '', trim( $value ) );

        if ( ! preg_match( '/^(\d{8,10})-(\d)$/', $value, $matches ) ) {
            return 'format';
        }

        return druo_col_nit_check_digit( $matches[1], (int) $matches[2] ) ? '' : 'check';
    }
}

if ( ! function_exists( 'druo_col_nit_field_validation' ) ) {
    /**
     * Reject a value that is not a valid Colombian NIT.
     *
     * @param array          $result
     * @param string         $value
     * @param array          $form
     * @param \GF_Field|null $field
     *
     * @return array
     */
    function druo_col_nit_field_validation( $result, $value, $form, $field ) {
        $fields  = druo_col_nit_validated_fields();
        $form_id = (int) rgar( $form, 'id' );
        if ( ! $field || ! isset( $fields[ $form_id ] ) || $fields[ $form_id ] !== (int) $field->id ) {
            return $result;
        }

        // Never overwrite a failure another rule already reported.
        if ( empty( $result['is_valid'] ) ) {
            return $result;
        }

        $value = trim( is_array( $value ) ? (string) reset( $value ) : (string) $value );
        // An empty value is covered by the field's own required rule.
        if ( '' === $value ) {
            return $result;
        }

        $error = druo_col_nit_check( $value );
        if ( '' !== $error ) {
            $messages           = druo_col_nit_messages( $form_id );
            $result['is_valid'] = false;
            $result['message']  = $messages[ $error ];
        }

        return $result;
    }

    add_filter( 'gform_field_validation', 'druo_col_nit_field_validation', 10, 4 );
}

if ( ! function_exists( 'druo_col_nit_placeholder' ) ) {
    /**
     * Placeholder from the spec (999.999.999-9 structure).
     *
     * @param array $form
     *
     * @return array
     */
    function druo_col_nit_placeholder( $form ) {
        $fields = druo_col_nit_validated_fields();
        $id     = (int) rgar( $form, 'id' );
        if ( ! isset( $fields[ $id ] ) || empty( $form['fields'] ) ) {
            return $form;
        }

        foreach ( $form['fields'] as $field ) {
            if ( (int) $field->id === $fields[ $id ] && '' === (string) $field->placeholder ) {
                $field->placeholder = '123.456.789-0';
            }
        }

        return $form;
    }

    add_filter( 'gform_pre_render', 'druo_col_nit_placeholder' );
}

if ( ! function_exists( 'druo_col_nit_live_validation_script' ) ) {
    /**
     * Live feedback while typing: same rules as the server side, no round trip.
     * Also restricts typing to digits, dots and the hyphen.
     *
     * @param array $form
     *
     * @return void
     */
    function druo_col_nit_live_validation_script( $form ) {
        $fields  = druo_col_nit_validated_fields();
        $form_id = (int) rgar( $form, 'id' );
        if ( ! isset( $fields[ $form_id ] ) ) {
            return;
        }

        $config = wp_json_encode(
            [
                'inputId'  => "input_{$form_id}_{$fields[ $form_id ]}",
                'messages' => druo_col_nit_messages( $form_id ),
            ]
        );

        $script = <<<'JS'
(function ($) {
    var cfg = __CONFIG__;
    var $input = $('#' + cfg.inputId);
    if (!$input.length || $input.data('druoNit')) { return; }
    $input.data('druoNit', true);

    var $feedback = $('<div class="druo-nit-feedback" aria-live="polite"></div>').hide();
    $input.closest('.ginput_container').after($feedback);

    function checkDigit(digits, check) {
        var weights = [3, 7, 13, 17, 19, 23, 29, 37, 41, 43];
        var arr = digits.split('').reverse();
        var sum = 0;
        for (var i = 0; i < arr.length; i++) {
            if (i >= weights.length) { return false; }
            sum += parseInt(arr[i], 10) * weights[i];
        }
        var mod = sum % 11;
        return (mod >= 2 ? 11 - mod : mod) === check;
    }

    function validate(raw) {
        var m = /^(\d{8,10})-(\d)$/.exec(raw.replace(/\./g, ''));
        if (!m) { return 'format'; }
        return checkDigit(m[1], parseInt(m[2], 10)) ? '' : 'check';
    }

    function render() {
        var value = $.trim($input.val() || '');
        $input.closest('.gfield').find('.gfield_validation_message').not($feedback).remove();
        if (value === '') {
            $feedback.hide().empty();
            $input.removeAttr('aria-invalid');
            return;
        }
        var error = validate(value);
        $feedback
            .text(error ? cfg.messages[error] : cfg.messages.success)
            .toggleClass('gfield_validation_message', !!error)
            .toggleClass('druo-nit-feedback--valid', !error)
            .show();
        $input.attr('aria-invalid', error ? 'true' : 'false');
    }

    var timer;
    $input.on('input', function () {
        var clean = $input.val().replace(/[^0-9.\-]/g, '');
        if (clean !== $input.val()) { $input.val(clean); }
        clearTimeout(timer);
        timer = setTimeout(render, 300);
    }).on('blur', render);

    if ($.trim($input.val() || '') !== '') { render(); }
})(jQuery);
JS;

        $script = str_replace( '__CONFIG__', $config, $script );
        $wrapper = '#gform_wrapper_' . $form_id;
        $css     = $wrapper . ' .druo-nit-feedback{margin-top:6px;font-size:.875rem}'
            // Error text in red: the live message and the one Gravity Forms renders after submit.
            . $wrapper . ' .druo-nit-feedback.gfield_validation_message,'
            . $wrapper . ' #field_' . $form_id . '_' . $fields[ $form_id ] . ' .validation_message{color:#c02b0a}'
            . $wrapper . ' .druo-nit-feedback--valid{color:#1a7f37}';

        GFFormDisplay::add_init_script(
            $form_id,
            'druo_col_nit_live_' . $form_id,
            GFFormDisplay::ON_PAGE_RENDER,
            "(function(){var s=document.createElement('style');s.textContent=" . wp_json_encode( $css ) . ';document.head.appendChild(s);})();' . $script
        );
    }

    add_action( 'gform_register_init_scripts', 'druo_col_nit_live_validation_script' );
}