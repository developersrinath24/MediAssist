<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <style>

        body {
            font-family: dejavusans;
            font-size: 10pt;
            color: #263b40;
        }

        .brand {
            color: #087e75;
            font-size: 22pt;
            font-weight: bold;
        }

        .report-title {
            font-size: 15pt;
            margin-top: 5px;
        }

        .metadata {
            font-size: 9pt;
            color: #607d8b;
            line-height: 1.6;
        }

        .summary {
            background-color: #e8f5f3;
            padding: 10px;
            margin-top: 15px;
            margin-bottom: 15px;
            font-size: 9pt;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th {
            background-color: #087e75;
            color: #ffffff;
            font-size: 9pt;
            padding: 7px;
            text-align: left;
        }

        td {
            padding: 6px;
            font-size: 8.5pt;
            border-bottom: 1px solid #dce5e5;
            vertical-align: top;
            word-wrap: break-word;
        }

        .alternate {
            background-color: #f2f8f7;
        }

        .active {
            color: #198754;
        }

        .inactive {
            color: #b7791f;
        }

        .deleted {
            color: #dc3545;
        }

        .empty {
            text-align: center;
            padding: 20px;
        }

    </style>

</head>

<body>

    <div class="brand">
        MediAssist
    </div>

    <div class="report-title">
        User Management Report
    </div>

    <div class="metadata">

        Generated on <?= esc($generatedAt) ?>

        <br>

        Report part <?= (int) $part ?>

        <br>

        Records in this report: <?= count($rows) ?>

    </div>

    <div class="summary">

        <strong>Search:</strong>

        <?= esc($filters['search'] === '' ? 'All' : $filters['search']) ?>

        &nbsp;&nbsp; | &nbsp;&nbsp;

        <strong>Role:</strong>

        <?= esc(ucfirst($filters['role'] ?: 'All')) ?>

        &nbsp;&nbsp; | &nbsp;&nbsp;

        <strong>Status:</strong>

        <?= esc(ucfirst($filters['status'] ?: 'All')) ?>

        &nbsp;&nbsp; | &nbsp;&nbsp;

        <strong>Records:</strong>

        <?= $filters['deleted'] === '1'
            ? 'Deleted users'
            : 'Current users' ?>

    </div>

    <table>

        <thead>

            <tr>

                <?php foreach ($headers as $header): ?>

                    <th>

                        <?= esc($header) ?>

                    </th>

                <?php endforeach; ?>

            </tr>

        </thead>

        <tbody>

            <?php if (empty($rows)): ?>

                <tr>

                    <td colspan="7" class="empty">

                        No matching users found.

                    </td>

                </tr>

            <?php else: ?>

                <?php foreach ($rows as $index => $row): ?>

                    <tr class="<?= $index % 2 === 0
                        ? 'alternate'
                        : '' ?>">

                        <td width="5%">
                            <?= (int) $row[0] ?>
                        </td>

                        <td width="19%">
                            <?= esc($row[1]) ?>
                        </td>

                        <td width="26%">
                            <?= esc($row[2]) ?>
                        </td>

                        <td width="10%">
                            <?= esc($row[3]) ?>
                        </td>

                        <td width="10%"
                            class="<?= esc(
                                strtolower($row[4]),
                                'attr'
                            ) ?>">

                            <?= esc($row[4]) ?>

                        </td>

                        <td width="15%">
                            <?= esc($row[5]) ?>
                        </td>

                        <td width="15%">
                            <?= esc($row[6]) ?>
                        </td>

                    </tr>

                <?php endforeach; ?>

            <?php endif; ?>

        </tbody>

    </table>

</body>

</html>
