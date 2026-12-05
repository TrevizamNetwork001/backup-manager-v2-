<?php

// Curated suggestions only. Lifecycle labels are indicative, not a vendor
// support guarantee. A model may appear under multiple practical device types.
$a10 = [
    'current' => ['TH3350', 'TH3350S', 'TH5840-11', 'TH5960', 'TH7440-11', 'TH7460S', 'TH7465', 'TH7650', 'TH7655S', 'TH8665S'],
    'legacy' => ['TH940', 'TH1040', 'TH1040S', 'TH1040F', 'TH3030S', 'TH1030S', 'TH4440', 'TH4440 N1SSL2', 'TH5440', 'TH5440 N1SSL2', 'TH5840', 'TH6440', 'TH7440', 'TH14045'],
];

$mikrotik = [
    'current' => ['CCR2004-1G-12S+2XS', 'CCR2004-16G-2S+', 'CCR2116-12G-4S+', 'CCR2216-1G-12XS-2XQ', 'RB5009UG+S+IN', 'RB5009UPr+S+IN', 'L009UiGS-RM', 'RB450Gx4', 'RB750Gr3 (hEX)', 'E50UG (hEX refresh)', 'E60iUGS (hEX S 2025)', 'RB760iGS (hEX S)', 'RB4011iGS+RM'],
    'legacy' => ['CCR1009-7G-1C-1S+', 'CCR1016-12G', 'CCR1016-12S-1S+', 'CCR1036-8G-2S+', 'CCR1036-8G-2S+EM', 'CCR1036-12G-4S', 'CCR1036-12G-4S-EM', 'CCR1072-1G-8S+', '1036 8G 2S+', 'RB450', 'RB450G', 'RB750', 'RB750G', 'RB750GL', 'RB750Gr2 (hEX)', 'RB750r2 (hEX lite)', 'RB750UPr2 (hEX PoE lite)', 'RB3011UiAS-RM', 'RB2011UiAS-RM', 'RB2011UiAS-IN', 'RB1100AHx4'],
];

$mikrotikSwitches = [
    'current' => ['CRS304-4XG-IN', 'CRS305-1G-4S+IN', 'CRS305-1G-4S+OUT', 'CRS309-1G-8S+IN', 'CRS310-1G-5S-4S+IN', 'CRS310-1G-5S-4S+OUT', 'CRS310-8G+2S+IN', 'CRS312-4C+8XG-RM', 'CRS317-1G-16S+RM', 'CRS318-1Fi-15Fr-2S-OUT', 'CRS318-16P-2S+OUT', 'CRS320-8P-8B-4S+RM', 'CRS326-24G-2S+IN', 'CRS326-24G-2S+RM', 'CRS326-24S+2Q+RM', 'CRS326-4C+20G+2Q+RM', 'CRS328-24P-4S+RM', 'CRS328-4C-20S-4S+RM', 'CRS354-48G-4S+2Q+RM', 'CRS354-48P-4S+2Q+RM'],
    'legacy' => ['CRS125-24G-1S-IN'],
];

return [
    'A10 Networks' => ['firewall' => $a10, 'router' => $a10],
    'C-DATA' => ['olt' => [
        'current' => ['FD1601S-B1', 'FD1601S-B2', 'FD1601S-C2', 'FD1602S-B1', 'FD1602S-C2', 'FD1604S-B1', 'FD1604E-C1', 'FD1608S-B1', 'FD1608S-B2', 'FD1616S-B2', 'FD1608Y', 'FDC600Y', 'FD1801S-C1', 'FD1801S-C2', 'FD1816S-B1', 'FD6700S'],
        'legacy' => [],
    ]],
    'Cisco' => [
        'switch' => [
            'current' => ['C9200', 'C9200L', 'C9300', 'C9300L', 'C9300X', 'C9400', 'C9500', 'C9500X', 'C9600'],
            'legacy' => ['C2960X-24TS-L', 'C2960X-48TS-L', 'C3650', 'C3850', 'Nexus 3064PQ', 'N3K-C3064PQ'],
        ],
        'router' => [
            'current' => ['ASR 9903', 'ASR 9904', 'ASR 9906', 'ASR 9910', 'ASR 9912', 'ASR 9922'],
            'legacy' => ['ASR1001', 'ASR1001-X', 'ASR1001-HX', 'ASR1002', 'ASR1002-F', 'ASR1002-X', 'ASR1002-HX', 'ASR1004', 'ASR1006', 'ASR1006-X', 'ASR1009-X', 'ASR1013'],
        ],
    ],
    'Datacom' => [
        'olt' => [
            'current' => ['DM4610', 'DM4610 4GPON', 'DM4610 8GPON', 'DM4611', 'DM4611 4GPON', 'DM4612', 'DM4612 8GPON', 'DM4615', 'DM4615 16GPON', 'DM4616', 'DM4616 4XGSPON', 'DM4618'],
            'legacy' => [],
        ],
        'switch' => [
            'current' => ['DM4050', 'DM4250', 'DM4360', 'DM4370', 'DM4372', 'DM4376', 'DM4380', 'DM4170', 'DM4270', 'DM4770', 'DM4780', 'DM4350', 'DM4340', 'DM4000', 'DM4100', 'DM2300', 'DM2100-EDD', 'DM-S100', 'DM-S300', 'DM1105E', 'DM1200E', 'DM1205E', 'DM1305E'],
            'legacy' => ['DM3000', 'DM2104', 'DM2104G1-EDD', 'DM2104G2-EDD', 'DM2104G2-EDD 2E1', 'DM2104G2-EDD 8E1', 'DM2106 4GX', 'DM2106 4GX+2E1', 'DM2106 4GX+8E1'],
        ],
    ],
    'FiberHome' => ['olt' => [
        'current' => ['AN6000-2', 'AN6000-7', 'AN6000-15', 'AN6000-17', 'AN6000T-17', 'AN6001-G16', 'AN6001-GF16', 'AN6001C-GF16'],
        'legacy' => ['AN5000', 'AN5116-02', 'AN5116-06', 'AN5116-06B', 'AN5516-01', 'AN5516-04', 'AN5516-04B', 'AN5516-06', 'AN5516-06B'],
    ]],
    'Hillstone' => ['firewall' => [
        'current' => [],
        'legacy' => ['SG-6000-E1600', 'SG-6000-E1600P', 'SG-6000-E1700', 'SG-6000-E2300', 'SG-6000-E2800', 'SG-6000-E3668P'],
    ]],
    'Huawei' => [
        'olt' => ['current' => ['MA5800-X2', 'MA5800-X7', 'MA5800-X15', 'MA5800-X17', 'MA5801', 'MA5801S'], 'legacy' => ['MA5608T', 'MA5680T', 'MA5683T']],
        'router' => [
            'current' => ['NE8000 M1A', 'NE8000 M1C', 'NE8000 M1D', 'NE8000 M1D-B', 'NE8000 F1A', 'NE8000 F8', 'NE8000 M4', 'NE8000 M6', 'NE8000 M8', 'NE8000 M14', 'NE8000 X4', 'NE8000 X8', 'NE8000 X16', 'NE8000E M1A', 'NE8000E M1C', 'NE8000E M1D', 'NE8000E F1A', 'NE8000E F1A-C', 'NE8000E F2C', 'NE8000E F2D', 'NE8000E F8', 'NE8000E M4', 'NE8000E M6', 'NE8000E M8', 'NE8000E M14', 'NE8000E X4', 'NE8000E X8', 'NE8000E X16', 'NE40E-X3A', 'NE40E-X8A', 'NE40E-X16A', 'NE40E-M16A', 'NE40E-M8A', 'NE40E-M2K', 'NE40E-M2K-B', 'NE40E-F1A-14H24Q'],
            'legacy' => ['NE40E-X3', 'NE40E-X8', 'NE40E-X16', 'NE20E-S2E', 'NE20E-S2F', 'NE20E-S4', 'NE20E-S8', 'NE20E-S8A', 'NE20E-S16', 'NE20E-S16A'],
        ],
        'switch' => [
            'current' => ['S5732-H24S6Q', 'S5732-H48S6Q', 'S5735-L24T4XE-A-V2', 'S5735-L48T4XE-A-V2', 'S5735-S24T4XE-Q-V2', 'S5735-S24T8J4XEZ-V2', 'S6720-30C-EI-24S-AC', 'S6720-54C-EI-48S-AC', 'S6730-H24X6C', 'S6730-H48X6C', 'S6730-H28Y4C', 'S6730-H24X4Y4C', 'CE6820H-48S6CQ', 'CE6820-48S6CQ-A', 'CE8850-64CQ-EI'],
            'legacy' => [],
        ],
    ],
    'Intelbras' => ['olt' => [
        'current' => ['OLT 8820 I', 'OLT 4840 E'],
        'legacy' => ['OLT 8820 G'],
    ]],
    'Juniper' => ['router' => [
        'current' => ['MX204', 'MX240', 'MX301', 'MX304', 'MX480', 'MX960', 'MX2008', 'MX2010', 'MX2020', 'MX10004', 'MX10008'],
        'legacy' => ['MX5', 'MX10', 'MX40', 'MX80', 'MX104', 'MX150', 'MX10003', 'MX10016'],
    ]],
    'MikroTik' => ['router' => $mikrotik, 'firewall' => $mikrotik, 'switch' => $mikrotikSwitches],
    'Parks' => ['olt' => [
        'current' => ['OLT 30028', 'OLT 40016', 'OLT 50028', 'OLT 50048'],
        'legacy' => ['OLT 30024'],
    ]],
    'VSOL' => ['olt' => [
        'current' => ['V1600GT', 'V1600GT-Z', 'V1600GS-R', 'V1600GS-F', 'V1600GS-ZF', 'V1600GS-O32', 'V1600G0-B', 'V1600G1-B', 'V1600G2-B', 'V1600G1-R', 'V1600G2-R', 'V1600G1WEO-B', 'V1600XG02', 'V1600XG02-W', 'V1600D-MINI', 'V1600D4-DP', 'V1600D4-BT', 'V1600D8', 'V1601E02-DP', 'V1601E04-DP', 'V1601E04-BT', 'V3600GS', 'V3600G1-C', 'V3600G1-R', 'V3600G2-R', 'V5600X2', 'V5600X7'],
        'legacy' => ['V1600G1', 'V1600D4-L', 'V1600D16', 'V3600D8'],
    ]],
    'ZTE' => [
        'olt' => [
            'current' => ['C350M', 'C600', 'C600H', 'C610', 'C610Z', 'C620', 'C650', 'C650H', 'C604L', 'C604Z', 'C608Z'],
            'legacy' => ['C300', 'C320', 'C350', 'ZXA10 C300', 'ZXA10 C320', 'ZXA10 C350'],
        ],
        'switch' => [
            'current' => [],
            'legacy' => ['ZXR10 5960-32DL', 'ZXR10 5960-64DL'],
        ],
    ],
];
