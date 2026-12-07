<?php

/*
 * Mensajes de validación en español (Constitución, principio 11).
 *
 * El portal se sirve con APP_LOCALE=es. Sin este archivo, cualquier
 * $request->validate() sin messages() propio mostraba el texto inglés:
 * un encargado leía "The name field is required." en su propio formulario.
 *
 * Las claves son las mismas que las de lang/en/validation.php, en el mismo
 * orden. Si Laravel añade una regla, el test de IdiomaTest falla en vez de
 * dejar que el mensaje salga en inglés en producción.
 */
return [

    /*
    |--------------------------------------------------------------------------
    | Mensajes de validación
    |--------------------------------------------------------------------------
    |
    | Aquí van los mensajes por defecto de cada regla del validador. Algunas
    | reglas tienen una variante por tipo de dato (between, max, min, size),
    | que se resuelve según lo que se esté validando.
    |
    */

    'accepted'             => 'El campo :attribute debe ser aceptado.',
    'accepted_if'          => 'El campo :attribute debe ser aceptado cuando :other es :value.',
    'active_url'           => 'El campo :attribute debe ser una URL válida.',
    'after'                => 'El campo :attribute debe ser una fecha posterior a :date.',
    'after_or_equal'       => 'El campo :attribute debe ser una fecha posterior o igual a :date.',
    'alpha'                => 'El campo :attribute solo debe contener letras.',
    'alpha_dash'           => 'El campo :attribute solo debe contener letras, números, guiones y guiones bajos.',
    'alpha_num'            => 'El campo :attribute solo debe contener letras y números.',
    'any_of'               => 'El campo :attribute no es válido.',
    'array'                => 'El campo :attribute debe ser un arreglo.',
    'ascii'                => 'El campo :attribute solo debe contener caracteres alfanuméricos y símbolos de un byte.',
    'before'               => 'El campo :attribute debe ser una fecha anterior a :date.',
    'before_or_equal'      => 'El campo :attribute debe ser una fecha anterior o igual a :date.',
    'between'              => [
        'array'   => 'El campo :attribute debe tener entre :min y :max elementos.',
        'file'    => 'El campo :attribute debe pesar entre :min y :max kilobytes.',
        'numeric' => 'El campo :attribute debe estar entre :min y :max.',
        'string'  => 'El campo :attribute debe tener entre :min y :max caracteres.',
    ],
    'boolean'              => 'El campo :attribute debe ser verdadero o falso.',
    'can'                  => 'El campo :attribute contiene un valor no autorizado.',
    'confirmed'            => 'La confirmación del campo :attribute no coincide.',
    'contains'             => 'Al campo :attribute le falta un valor obligatorio.',
    'current_password'     => 'La contraseña no es correcta.',
    'date'                 => 'El campo :attribute debe ser una fecha válida.',
    'date_equals'          => 'El campo :attribute debe ser una fecha igual a :date.',
    'date_format'          => 'El campo :attribute debe coincidir con el formato :format.',
    'decimal'              => 'El campo :attribute debe tener :decimal decimales.',
    'declined'             => 'El campo :attribute debe ser rechazado.',
    'declined_if'          => 'El campo :attribute debe ser rechazado cuando :other es :value.',
    'different'            => 'El campo :attribute y :other deben ser diferentes.',
    'digits'               => 'El campo :attribute debe tener :digits dígitos.',
    'digits_between'       => 'El campo :attribute debe tener entre :min y :max dígitos.',
    'dimensions'           => 'El campo :attribute tiene dimensiones de imagen no válidas.',
    'distinct'             => 'El campo :attribute tiene un valor duplicado.',
    'doesnt_contain'       => 'El campo :attribute no debe contener ninguno de los siguientes valores: :values.',
    'doesnt_end_with'      => 'El campo :attribute no debe terminar con uno de los siguientes valores: :values.',
    'doesnt_start_with'    => 'El campo :attribute no debe comenzar con uno de los siguientes valores: :values.',
    'email'                => 'El campo :attribute debe ser una dirección de correo válida.',
    'encoding'             => 'El campo :attribute debe estar codificado en :encoding.',
    'ends_with'            => 'El campo :attribute debe terminar con uno de los siguientes valores: :values.',
    'enum'                 => 'El :attribute seleccionado no es válido.',
    'exists'               => 'El :attribute seleccionado no es válido.',
    'extensions'           => 'El campo :attribute debe tener una de las siguientes extensiones: :values.',
    'file'                 => 'El campo :attribute debe ser un archivo.',
    'filled'               => 'El campo :attribute debe tener un valor.',
    'gt'                   => [
        'array'   => 'El campo :attribute debe tener más de :value elementos.',
        'file'    => 'El campo :attribute debe pesar más de :value kilobytes.',
        'numeric' => 'El campo :attribute debe ser mayor que :value.',
        'string'  => 'El campo :attribute debe tener más de :value caracteres.',
    ],
    'gte'                  => [
        'array'   => 'El campo :attribute debe tener :value elementos o más.',
        'file'    => 'El campo :attribute debe pesar :value kilobytes o más.',
        'numeric' => 'El campo :attribute debe ser mayor o igual que :value.',
        'string'  => 'El campo :attribute debe tener :value caracteres o más.',
    ],
    'hex_color'            => 'El campo :attribute debe ser un color hexadecimal válido.',
    'image'                => 'El campo :attribute debe ser una imagen.',
    'in'                   => 'El :attribute seleccionado no es válido.',
    'in_array'             => 'El campo :attribute debe existir en :other.',
    'in_array_keys'        => 'El campo :attribute debe contener al menos una de las siguientes claves: :values.',
    'integer'              => 'El campo :attribute debe ser un número entero.',
    'ip'                   => 'El campo :attribute debe ser una dirección IP válida.',
    'ipv4'                 => 'El campo :attribute debe ser una dirección IPv4 válida.',
    'ipv6'                 => 'El campo :attribute debe ser una dirección IPv6 válida.',
    'json'                 => 'El campo :attribute debe ser una cadena JSON válida.',
    'list'                 => 'El campo :attribute debe ser una lista.',
    'lowercase'            => 'El campo :attribute debe estar en minúsculas.',
    'lt'                   => [
        'array'   => 'El campo :attribute debe tener menos de :value elementos.',
        'file'    => 'El campo :attribute debe pesar menos de :value kilobytes.',
        'numeric' => 'El campo :attribute debe ser menor que :value.',
        'string'  => 'El campo :attribute debe tener menos de :value caracteres.',
    ],
    'lte'                  => [
        'array'   => 'El campo :attribute no debe tener más de :value elementos.',
        'file'    => 'El campo :attribute debe pesar :value kilobytes o menos.',
        'numeric' => 'El campo :attribute debe ser menor o igual que :value.',
        'string'  => 'El campo :attribute debe tener :value caracteres o menos.',
    ],
    'mac_address'          => 'El campo :attribute debe ser una dirección MAC válida.',
    'max'                  => [
        'array'   => 'El campo :attribute no debe tener más de :max elementos.',
        'file'    => 'El campo :attribute no debe pesar más de :max kilobytes.',
        'numeric' => 'El campo :attribute no debe ser mayor que :max.',
        'string'  => 'El campo :attribute no debe tener más de :max caracteres.',
    ],
    'max_digits'           => 'El campo :attribute no debe tener más de :max dígitos.',
    'mimes'                => 'El campo :attribute debe ser un archivo de tipo :values.',
    'mimetypes'            => 'El campo :attribute debe ser un archivo de tipo :values.',
    'min'                  => [
        'array'   => 'El campo :attribute debe tener al menos :min elementos.',
        'file'    => 'El campo :attribute debe pesar al menos :min kilobytes.',
        'numeric' => 'El campo :attribute debe ser al menos :min.',
        'string'  => 'El campo :attribute debe tener al menos :min caracteres.',
    ],
    'min_digits'           => 'El campo :attribute debe tener al menos :min dígitos.',
    'missing'              => 'El campo :attribute no debe estar presente.',
    'missing_if'           => 'El campo :attribute no debe estar presente cuando :other es :value.',
    'missing_unless'       => 'El campo :attribute no debe estar presente a menos que :other sea :value.',
    'missing_with'         => 'El campo :attribute no debe estar presente cuando :values está presente.',
    'missing_with_all'     => 'El campo :attribute no debe estar presente cuando :values están presentes.',
    'multiple_of'          => 'El campo :attribute debe ser múltiplo de :value.',
    'not_in'               => 'El :attribute seleccionado no es válido.',
    'not_regex'            => 'El formato del campo :attribute no es válido.',
    'numeric'              => 'El campo :attribute debe ser un número.',
    'password'             => [
        'letters'       => 'El campo :attribute debe contener al menos una letra.',
        'mixed'         => 'El campo :attribute debe contener al menos una letra mayúscula y una minúscula.',
        'numbers'       => 'El campo :attribute debe contener al menos un número.',
        'symbols'       => 'El campo :attribute debe contener al menos un símbolo.',
        'uncompromised' => 'El :attribute proporcionado apareció en una filtración de datos. Elija otro :attribute.',
    ],
    'present'              => 'El campo :attribute debe estar presente.',
    'present_if'           => 'El campo :attribute debe estar presente cuando :other es :value.',
    'present_unless'       => 'El campo :attribute debe estar presente a menos que :other sea :value.',
    'present_with'         => 'El campo :attribute debe estar presente cuando :values está presente.',
    'present_with_all'     => 'El campo :attribute debe estar presente cuando :values están presentes.',
    'prohibited'           => 'El campo :attribute no está permitido.',
    'prohibited_if'        => 'El campo :attribute no está permitido cuando :other es :value.',
    'prohibited_if_accepted' => 'El campo :attribute no está permitido cuando :other es aceptado.',
    'prohibited_if_declined' => 'El campo :attribute no está permitido cuando :other es rechazado.',
    'prohibited_unless'    => 'El campo :attribute no está permitido a menos que :other esté en :values.',
    'prohibits'            => 'El campo :attribute impide que :other esté presente.',
    'regex'                => 'El formato del campo :attribute no es válido.',
    'required'             => 'El campo :attribute es obligatorio.',
    'required_array_keys'  => 'El campo :attribute debe contener entradas para: :values.',
    'required_if'          => 'El campo :attribute es obligatorio cuando :other es :value.',
    'required_if_accepted' => 'El campo :attribute es obligatorio cuando :other es aceptado.',
    'required_if_declined' => 'El campo :attribute es obligatorio cuando :other es rechazado.',
    'required_unless'      => 'El campo :attribute es obligatorio a menos que :other esté en :values.',
    'required_with'        => 'El campo :attribute es obligatorio cuando :values está presente.',
    'required_with_all'    => 'El campo :attribute es obligatorio cuando :values están presentes.',
    'required_without'     => 'El campo :attribute es obligatorio cuando :values no está presente.',
    'required_without_all' => 'El campo :attribute es obligatorio cuando ninguno de :values está presente.',
    'same'                 => 'El campo :attribute debe coincidir con :other.',
    'size'                 => [
        'array'   => 'El campo :attribute debe contener :size elementos.',
        'file'    => 'El campo :attribute debe pesar :size kilobytes.',
        'numeric' => 'El campo :attribute debe ser :size.',
        'string'  => 'El campo :attribute debe tener :size caracteres.',
    ],
    'starts_with'          => 'El campo :attribute debe comenzar con uno de los siguientes valores: :values.',
    'string'               => 'El campo :attribute debe ser una cadena de texto.',
    'timezone'             => 'El campo :attribute debe ser una zona horaria válida.',
    'unique'               => 'El valor de :attribute ya está registrado.',
    'uploaded'             => 'No se pudo subir el :attribute.',
    'uppercase'            => 'El campo :attribute debe estar en mayúsculas.',
    'url'                  => 'El campo :attribute debe ser una URL válida.',
    'ulid'                 => 'El campo :attribute debe ser un ULID válido.',
    'uuid'                 => 'El campo :attribute debe ser un UUID válido.',

    /*
    |--------------------------------------------------------------------------
    | Mensajes personalizados
    |--------------------------------------------------------------------------
    |
    | Aquí se puede fijar un mensaje para un campo y una regla concretos con
    | la convención "campo.regla". Por ahora los mensajes propios viven en
    | cada controlador, junto a sus reglas.
    |
    */

    'custom' => [
        'attribute-name' => [
            'rule-name' => 'custom-message',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Nombres de los campos
    |--------------------------------------------------------------------------
    |
    | Sin este mapa, el mensaje diría "El campo establecimiento_id es
    | obligatorio". Con él dice "El campo establecimiento es obligatorio".
    |
    | Solo van los campos que el portal valida de verdad, con el nombre que
    | usa el formulario: no se inventan claves que nadie valida.
    |
    */

    'attributes' => [
        'accion'                   => 'acción',
        'activo'                   => 'activo',
        'actual'                   => 'contraseña actual',
        'alcance'                  => 'alcance',
        'ambito'                   => 'ámbito',
        'anio'                     => 'año',
        'archivo'                  => 'archivo',
        'codigo'                   => 'código',
        'decision'                 => 'decisión',
        'desde_mes'                => 'mes de inicio',
        'email'                    => 'correo electrónico',
        'envio_id'                 => 'envío',
        'establecimiento_id'       => 'establecimiento',
        'establecimientos'         => 'establecimientos',
        'establecimientos.*'       => 'establecimiento',
        'estado'                   => 'estado',
        'fecha'                    => 'fecha',
        'fecha_limite'             => 'fecha límite',
        'fecha_limite_manual'      => 'fecha límite manual',
        'hojas'                    => 'hojas',
        'mes'                      => 'mes',
        'motivo'                   => 'motivo',
        'name'                     => 'nombre',
        'nombre'                   => 'nombre',
        'orden'                    => 'orden',
        'password'                 => 'contraseña',
        'password_confirmation'    => 'confirmación de contraseña',
        'region'                   => 'región',
        'rol'                      => 'rol',
        'serie_excel'              => 'nombre de la serie en Excel',
        'serie_id'                 => 'serie',
        'serie_interna'            => 'nombre interno de la serie',
        'series'                   => 'series',
        'series.*.obligatoria'     => 'obligatoriedad de la serie',
        'series.*.vigente_desde'   => 'vigencia desde',
        'series.*.vigente_hasta'   => 'vigencia hasta',
        'servicio_id'              => 'servicio',
        'texto'                    => 'texto de la observación',
        'tipo'                     => 'tipo',
        'version'                  => 'versión',
        'vigente_hasta'            => 'vigencia hasta',
    ],

];
