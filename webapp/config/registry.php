<?php

/*
| Registry settings and the controlled vocabularies used in forms, validation,
| import and export. Changing a key after data exists needs a data migration;
| changing a label does not.
*/
return [
    'demo' => (bool) env('DEMO_MODE', false),
    'demo_password' => env('DEMO_PASSWORD'),
    'require_2fa' => (bool) env('REQUIRE_2FA', true),
    'follow_up_months' => 12,
    'import_max_rows' => 1000,

    'roles' => [
        'admin' => 'Registry admin',
        'clinician' => 'Clinician',
        'researcher' => 'Researcher',
    ],
    'consent' => [
        'obtained' => 'Obtained',
        'waived' => 'Waived by ethics committee',
        'pending' => 'Pending',
        'withdrawn' => 'Withdrawn',
    ],
    // Only these patients are visible to researchers and in de-identified exports.
    'research_consent' => ['obtained', 'waived'],
    'vital_status' => ['alive' => 'Alive', 'deceased' => 'Deceased', 'unknown' => 'Unknown'],
    'cause_of_death' => ['prostate_cancer' => 'Prostate cancer', 'other' => 'Other cause', 'unknown' => 'Unknown'],
    'insurance' => ['bpjs' => 'BPJS Kesehatan', 'private' => 'Private insurance', 'self' => 'Self-pay', 'other' => 'Other'],
    'family_history' => ['yes' => 'Yes', 'no' => 'No', 'unknown' => 'Unknown'],
    'biopsy_method' => ['trus' => 'TRUS-guided', 'transperineal' => 'Transperineal', 'mri_fusion' => 'MRI fusion', 'turp' => 'TURP specimen', 'other' => 'Other'],
    'histology' => ['acinar' => 'Acinar adenocarcinoma', 'ductal' => 'Ductal adenocarcinoma', 'neuroendocrine' => 'Neuroendocrine / small cell', 'other' => 'Other'],
    'ct' => ['TX', 'T1a', 'T1b', 'T1c', 'T2a', 'T2b', 'T2c', 'T3a', 'T3b', 'T4'],
    'cn' => ['NX', 'N0', 'N1'],
    'cm' => ['MX', 'M0', 'M1a', 'M1b', 'M1c'],
    'gleason' => [3, 4, 5],
    'risk' => [
        'low' => 'Low',
        'intermediate' => 'Intermediate',
        'high' => 'High',
        'locally_advanced' => 'Locally advanced',
        'metastatic' => 'Metastatic',
    ],
    'treatment' => [
        'active_surveillance' => 'Active surveillance',
        'watchful_waiting' => 'Watchful waiting',
        'radical_prostatectomy' => 'Radical prostatectomy',
        'ebrt' => 'External beam radiotherapy',
        'brachytherapy' => 'Brachytherapy',
        'adt' => 'Androgen deprivation (LHRH)',
        'orchiectomy' => 'Bilateral orchiectomy',
        'arpi' => 'ARPI (abiraterone, enzalutamide...)',
        'chemotherapy' => 'Chemotherapy',
        'turp' => 'TURP (palliative)',
        'other' => 'Other',
    ],
    'margin' => ['negative' => 'Negative', 'positive' => 'Positive', 'not_reported' => 'Not reported'],
    'modality' => ['mri' => 'mpMRI prostate', 'bone_scan' => 'Bone scan', 'psma_pet' => 'PSMA PET/CT', 'choline_pet' => 'Choline PET/CT', 'fluoride_pet' => 'Fluoride PET', 'ct' => 'CT scan', 'other' => 'Other'],
    'imaging_result' => ['negative' => 'Negative', 'positive' => 'Positive', 'equivocal' => 'Equivocal'],
    'disease_status' => [
        'no_evidence' => 'No evidence of disease',
        'stable' => 'Stable disease',
        'biochemical_recurrence' => 'Biochemical recurrence',
        'local_recurrence' => 'Local recurrence',
        'metastatic_progression' => 'Metastatic progression',
        'crpc' => 'Castration-resistant',
    ],
    'attachment' => ['lab' => 'Lab result', 'pathology' => 'Pathology report', 'radiology' => 'Radiology', 'operative' => 'Operative report'],
];
