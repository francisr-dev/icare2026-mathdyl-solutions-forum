<?php

$defaultDatasetPath = dirname(base_path())
    .DIRECTORY_SEPARATOR.'data'
    .DIRECTORY_SEPARATOR.'BetterGov'
    .DIRECTORY_SEPARATOR.'DPWH_Projects'
    .DIRECTORY_SEPARATOR.'dpwh_region_year_panel_2016_2026.xlsx';

$defaultProjectsPath = dirname(base_path())
    .DIRECTORY_SEPARATOR.'data'
    .DIRECTORY_SEPARATOR.'BetterGov'
    .DIRECTORY_SEPARATOR.'DPWH_Projects'
    .DIRECTORY_SEPARATOR.'DPWH_Projects_Region_4A_Cleaned_Cabuyao_City_Laguna.csv';

return [
    'dataset_path' => env('DPWH_PANEL_PATH') ?: $defaultDatasetPath,
    'projects_path' => env('DPWH_PROJECTS_PATH') ?: $defaultProjectsPath,
];
