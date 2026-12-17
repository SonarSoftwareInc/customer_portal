<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Validation Language Lines
    |--------------------------------------------------------------------------
    |
    | The following language lines contain the default error messages used by
    | the validator class. Some of these rules have multiple versions such
    | as the size rules. Feel free to tweak each of these messages here.
    |
    */

    'accepted' => 'Le :attribute doit être accepté.',
    'accepted_if' => 'Le champ :attribute doit être accepté quand :other a la valeur :value.',
    'active_url' => 'Le :attribute n’est pas une URL valide.',
    'after' => 'Le :attribute doit être une date postérieure à :date.',
    'after_or_equal' => 'Le champ :attribute doit être une date postérieure ou égale à :date.',
    'alpha' => 'Le :attribute peut contenir uniquement des lettres.',
    'alpha_dash' => 'Le :attribute peut contenir uniquement des lettres, des chiffres et des tirets.',
    'alpha_num' => 'Le :attribute peut contenir uniquement des lettres et des chiffres.',
    'array' => 'Le :attribute doit être un tableau.',
    'ascii' => 'Le champ :attribute ne doit contenir que des caractères alphanumériques et des symboles codés sur un octet.',
    'before' => 'Le :attribute doit être une date avant :date.',
    'before_or_equal' => 'Le champ :attribute doit être une date antérieure ou égale à :date.',
    'between' => [
        'array' => 'Le :attribute doit être comprise entre :min and :max items.',
        'file' => 'Le :attribute doit être comprise entre :min et :max kilobytes.',
        'numeric' => 'Le :attribute doit être comprise entre :min et :max.',
        'string' => 'Le :attribute doit être comprise entre :min and :max characters.',
    ],
    'boolean' => 'Le :attribute domaine doit être vrai ou faux.',
    'confirmed' => 'Le :attribute confirmation ne correspond pas à.',
    'current_password' => 'Le mot de passe est incorrect.',
    'date' => 'Le :attribute n’est pas une date valide.',
    'date_equals' => 'Le champ :attribute doit être une date égale à :date.',
    'date_format' => 'Le :attribute ne correspond pas au format :format.',
    'decimal' => 'Le champ :attribute doit comporter :decimal décimales.',
    'declined' => 'Le champ :attribute doit être décliné.',
    'declined_if' => 'Le champ :attribute doit être décliné quand :other a la valeur :value.',
    'different' => 'Le :attribute et :other doit être différent.',
    'digits' => 'Le :attribute doit être :digits digits.',
    'digits_between' => 'Le :attribute doit être comprise entre :min et :max digits.',
    'dimensions' => 'La taille de l’image :attribute n’est pas conforme.',
    'distinct' => 'Le :attribute champ a une valeur en double.',
    'doesnt_end_with' => 'Le champ :attribute ne doit pas se terminer par l’une des valeurs suivantes : :values.',
    'doesnt_start_with' => 'Le champ :attribute ne doit pas commencer par l’une des valeurs suivantes : :values.',
    'email' => 'Le :attribute doit être une adresse email valide.',
    'ends_with' => 'Le champ :attribute doit se terminer par l’une des valeurs suivantes : :values.',
    'enum' => 'Le champ :attribute sélectionné n’est pas valide.',
    'exists' => 'Le selected :attribute n’est pas valide.',
    'file' => 'Le champ :attribute doit être un fichier.',
    'filled' => 'Le :attribute le champ est requis.',
    'gt' => [
        'array' => 'Le tableau :attribute doit contenir plus de :value éléments.',
        'file' => 'La taille du fichier de :attribute doit être supérieure à :value kilo-octets.',
        'numeric' => 'La valeur de :attribute doit être supérieure à :value.',
        'string' => 'Le texte :attribute doit contenir plus de :value caractères.',
    ],
    'gte' => [
        'array' => 'Le tableau :attribute doit contenir au moins :value éléments.',
        'file' => 'La taille du fichier de :attribute doit être supérieure ou égale à :value kilo-octets.',
        'numeric' => 'La valeur de :attribute doit être supérieure ou égale à :value.',
        'string' => 'Le texte :attribute doit contenir au moins :value caractères.',
    ],
    'image' => 'Le :attribute doit être une image.',
    'in' => 'Le sélectionné :attribute n’est pas valide.',
    'in_array' => 'Le :attribute champ n’existe pas dans :other.',
    'integer' => 'Le :attribute doit être un entier.',
    'ip' => 'Le :attribute doit être une adresse IP valide.',
    'ipv4' => 'Le champ :attribute doit être une adresse IPv4 valide.',
    'ipv6' => 'Le champ :attribute doit être une adresse IPv6 valide.',
    'json' => 'Le :attribute doit être une chaîne JSON valide.',
    'lowercase' => 'Le champ :attribute doit être en minuscules.',
    'lt' => [
        'array' => 'Le tableau :attribute doit contenir moins de :value éléments.',
        'file' => 'La taille du fichier de :attribute doit être inférieure à :value kilo-octets.',
        'numeric' => 'La valeur de :attribute doit être inférieure à :value.',
        'string' => 'Le texte :attribute doit contenir moins de :value caractères.',
    ],
    'lte' => [
        'array' => 'Le tableau :attribute doit contenir au plus :value éléments.',
        'file' => 'La taille du fichier de :attribute doit être inférieure ou égale à :value kilo-octets.',
        'numeric' => 'La valeur de :attribute doit être inférieure ou égale à :value.',
        'string' => 'Le texte :attribute doit contenir au plus :value caractères.',
    ],
    'mac_address' => 'Le champ :attribute doit être une adresse MAC valide.',
    'max' => [
        'array' => 'Le :attribute ne peut pas avoir plus de :max éléments.',
        'file' => 'Le :attribute ne peut pas être supérieure à :max kilobytes.',
        'numeric' => 'Le :attribute ne peut pas être supérieure à :max.',
        'string' => 'Le :attribute ne peut pas être supérieure à :max characters.',
    ],
    'max_digits' => 'Le champ :attribute ne doit pas avoir plus de :max chiffres.',
    'mimes' => 'Le :attribute type de doit être un fichier de: :values.',
    'mimetypes' => 'Le champ :attribute doit être un fichier de type : :values.',
    'min' => [
        'array' => 'Le :attribute doit être au moins :min items.',
        'file' => 'Le :attribute doit être au moins :min kilobytes.',
        'numeric' => 'Le :attribute doit être au moins :min.',
        'string' => 'Le :attribute doit être au moins :min characters.',
    ],
    'min_digits' => 'Le champ :attribute doit avoir au moins :min chiffres.',
    'missing' => 'Le champ :attribute doit être absent.',
    'missing_if' => 'Le champ :attribute doit être absent quand :other a la valeur :value.',
    'missing_unless' => 'Le champ :attribute doit être absent sauf si :other a la valeur :value.',
    'missing_with' => 'Le champ :attribute doit être absent quand :values est présent.',
    'missing_with_all' => 'Le champ :attribute doit être absent quand :values sont présents.',
    'multiple_of' => 'La valeur de :attribute doit être un multiple de :value.',
    'not_in' => 'Le sélectionné :attribute n’est pas valide.',
    'not_regex' => 'Le format du champ :attribute n’est pas valide.',
    'numeric' => 'Le :attribute doit être un numéro.',
    'password' => [
        'letters' => 'Le champ :attribute doit contenir au moins une lettre.',
        'mixed' => 'Le champ :attribute doit contenir au moins une majuscule et une minuscule.',
        'numbers' => 'Le champ :attribute doit contenir au moins un chiffre.',
        'symbols' => 'Le champ :attribute doit contenir au moins un symbole.',
        'uncompromised' => 'La valeur du champ :attribute est apparue dans une fuite de données. Veuillez choisir une valeur différente pour :attribute.',
    ],
    'present' => 'Le :attribute domaine doit être présent.',
    'prohibited' => 'Le champ :attribute est interdit.',
    'prohibited_if' => 'Le champ :attribute est interdit quand :other a la valeur :value.',
    'prohibited_unless' => 'Le champ :attribute est interdit à moins que :other ait l’une des valeurs :values.',
    'prohibits' => 'Le champ :attribute interdit la présence de :other.',
    'regex' => 'Le :attribute format n’est pas valide.',
    'required' => 'Le :attribute le champ est requis.',
    'required_array_keys' => 'Le champ :attribute doit contenir des entrées pour : :values.',
    'required_if' => 'Le :attribute le champ est requis :other est :value.',
    'required_if_accepted' => 'Le champ :attribute est obligatoire quand :other a été accepté.',
    'required_unless' => 'Le :attribute le champ est requis à moins que :other est en :values.',
    'required_with' => 'Le :attribute le champ est requis quand :values is present.',
    'required_with_all' => 'Le :attribute le champ est requis :values is present.',
    'required_without' => 'Le :attribute le champ est requis :values is not present.',
    'required_without_all' => 'Le :attribute le champ est requis lorsque aucune des :values sont présents.',
    'same' => 'Le :attribute et :other doivent correspondre.',
    'size' => [
        'array' => 'Le :attribute doit contenir :size items.',
        'file' => 'Le :attribute doit être :size kilobytes.',
        'numeric' => 'Le :attribute doit être :size.',
        'string' => 'Le :attribute doit être :size characters.',
    ],
    'starts_with' => 'Le champ :attribute doit commencer par l’une des valeurs suivantes : :values.',
    'string' => 'The :attribute doit être une chaîne.',
    'timezone' => 'The :attribute doit être une zone valide.',
    'unique' => 'The :attribute a déjà été pris.',
    'uploaded' => 'Le fichier du champ :attribute n’a pu être téléversé.',
    'uppercase' => 'Le champ :attribute doit être en majuscules.',
    'url' => 'The :attribute format n’est pas valide.',
    'ulid' => 'Le champ :attribute doit être un ULID valide.',
    'uuid' => 'Le champ :attribute doit être un UUID valide.',

    /*
    |--------------------------------------------------------------------------
    | Custom Validation Language Lines
    |--------------------------------------------------------------------------
    |
    | Here you may specify custom validation messages for attributes using the
    | convention "attribute.rule" to name the lines. This makes it quick to
    | specify a specific custom language line for a given attribute rule.
    |
    */

    'custom' => [
        'attribute-name' => [
            'rule-name' => 'custom-message',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Custom Validation Attributes
    |--------------------------------------------------------------------------
    |
    | The following language lines are used to swap attribute place-holders
    | with something more reader friendly such as E-Mail Address instead
    | of "email". This simply helps us make messages a little cleaner.
    |
    */

    'attributes' => [
        'cc-number' => 'Numéro de carte de crédit',
        'name' => 'nom',
        'expirationDate' => 'date d’expiration',
        'role' => 'rôle',
        'email_address' => 'adresse de courriel',
        'work_phone' => 'Téléphone au travail',
        'mobile_phone' => 'Téléphone cellulaire',
        'home_phone' => 'Téléphone à la maison',
        'fax' => 'Télécopieur',
        'current_password' => 'mot de passe actuel',
        'new_password' => 'nouveau mot de passe',
        'new_card' => 'nouvelle carte',
        'payment_method' => 'mode de paiement',
        'paypal' => 'PayPal',
        'subject' => 'Objet',
        'description' => 'description',
    ],

];
