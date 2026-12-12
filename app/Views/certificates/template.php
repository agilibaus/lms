<?php

declare(strict_types=1);

/**
 * Template del certificato reso in PDF da Dompdf (A4 orizzontale).
 * Niente flexbox/grid: Dompdf supporta in modo affidabile solo il box model classico.
 *
 * Dal 12/12 (Alessandro) con l'ente in cima, la firma in basso a destra e
 * il piede con indirizzo e dati fiscali, da Impostazioni › Attestati
 * (`App\Core\Attestato`). La cornice occupa tutto il foglio: prima ne
 * lasciava vuoto un quarto in basso. Dompdf conta 96 pixel per pollice:
 * il foglio e' 1123 × 794 pixel.
 *
 * @var string $code
 * @var string $fullName
 * @var string $courseTitle
 * @var \DateTimeImmutable $issuedAt
 * @var string $verifyUrl
 */
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <style>
        @page { margin: 0; }
        body {
            margin: 0;
            font-family: DejaVu Sans, sans-serif;
            color: #1f2a24;
        }
        .sheet {
            margin: 28px;
            padding: 48px 56px 0;
            border: 3px solid #7ba05b;
            height: 676px;
            text-align: center;
            position: relative;
        }
        .brand-logo {
            margin-bottom: 8px;
        }
        .brand {
            font-size: 14px;
            letter-spacing: 3px;
            text-transform: uppercase;
            color: #7ba05b;
        }
        .title {
            margin-top: 44px;
            font-size: 32px;
            letter-spacing: 1px;
        }
        .intro {
            margin-top: 30px;
            font-size: 13px;
            color: #5a6b60;
        }
        .name {
            margin-top: 10px;
            font-size: 27px;
            font-weight: bold;
        }
        .course {
            margin-top: 22px;
            font-size: 18px;
        }
        /* Data, codice e firma in fondo, sopra il piede. */
        .basso {
            position: absolute;
            left: 56px;
            right: 56px;
            bottom: 52px;
        }
        .basso table {
            width: 100%;
            border-collapse: collapse;
        }
        .basso td {
            vertical-align: bottom;
            padding: 0;
        }
        .meta {
            text-align: left;
            font-size: 11px;
            color: #5a6b60;
            line-height: 1.7;
        }
        .firma {
            width: 240px;
            text-align: center;
        }
        .firma img {
            max-width: 240px;
            height: 56px;
        }
        .firma-testo {
            margin-top: 4px;
            padding-top: 6px;
            border-top: 1px solid #c9d6c0;
            font-size: 11px;
            color: #5a6b60;
            line-height: 1.6;
        }
        .firma-nome {
            font-size: 12px;
            color: #1f2a24;
        }
        .piede {
            position: absolute;
            left: 56px;
            right: 56px;
            bottom: 16px;
            padding-top: 8px;
            border-top: 1px solid #e3eadc;
            font-size: 9px;
            color: #5a6b60;
        }
        .code {
            font-family: DejaVu Sans Mono, monospace;
            font-size: 12px;
            letter-spacing: 1px;
        }
    </style>
</head>
<body>
<div class="sheet">
    <?php /* Il logo di Aspetto (06/12) e l'ente che rilascia l'attestato
             (12/12): senza ente, il nome di Aspetto. Senza logo, solo il nome. */ ?>
    <?php $logoCertificato = App\Core\Marchio::logoDataUri(); ?>
    <?php if ($logoCertificato !== null): ?>
        <div class="brand-logo"><img src="<?= $logoCertificato ?>" alt="" width="56" height="56"></div>
    <?php endif; ?>
    <div class="brand"><?= htmlspecialchars(App\Core\Attestato::ente()) ?></div>

    <div class="title">Attestato di completamento</div>

    <div class="intro">Si certifica che</div>
    <div class="name"><?= htmlspecialchars($fullName) ?></div>

    <div class="intro">ha completato con successo il corso</div>
    <div class="course"><?= htmlspecialchars($courseTitle) ?></div>

    <?php
    $firma = App\Core\Attestato::firmaDataUri();
    $ruolo = App\Core\Attestato::testo(App\Core\Attestato::KEY_RUOLO);
    $firmatario = App\Core\Attestato::testo(App\Core\Attestato::KEY_FIRMATARIO);
    $piede = App\Core\Attestato::piede();
    ?>
    <div class="basso">
        <table>
            <tr>
                <td class="meta">
                    Rilasciato il <?= htmlspecialchars($issuedAt->format('d/m/Y')) ?><br>
                    Codice di verifica: <span class="code"><?= htmlspecialchars($code) ?></span>
                    <?php if (trim($verifyUrl, '/') !== ''): ?>
                        <br>Verifica online: <?= htmlspecialchars($verifyUrl) ?>
                    <?php endif; ?>
                </td>
                <?php /* Senza immagine, con ruolo o nome: la riga resta, e la
                         firma si mette a mano sul foglio stampato. */ ?>
                <?php if ($firma !== null || $ruolo !== '' || $firmatario !== ''): ?>
                    <td class="firma">
                        <?php if ($firma !== null): ?>
                            <img src="<?= $firma ?>" alt="">
                        <?php endif; ?>
                        <div class="firma-testo">
                            <?= htmlspecialchars($ruolo) ?>
                            <?php if ($ruolo !== '' && $firmatario !== ''): ?><br><?php endif; ?>
                            <?php if ($firmatario !== ''): ?><span class="firma-nome"><?= htmlspecialchars($firmatario) ?></span><?php endif; ?>
                        </div>
                    </td>
                <?php endif; ?>
            </tr>
        </table>
    </div>

    <?php if ($piede !== ''): ?>
        <div class="piede"><?= htmlspecialchars($piede) ?></div>
    <?php endif; ?>
</div>
</body>
</html>
