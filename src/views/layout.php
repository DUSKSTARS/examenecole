<?php
declare(strict_types=1);

$title = match ($page) {
    'login' => 'Connexion',
    'register' => 'Inscription étudiante',
    'dashboard' => 'Tableau de bord',
    'students' => 'Étudiants',
    'academic' => 'Gestion académique',
    'payments' => 'Paiements',
    'bilan' => 'Bilan financier',
    'statistics' => 'Statistiques des résultats',
    'attendance' => 'Présences',
    'exams', 'exam_form', 'exam_show' => 'Examens',
    'my_exams', 'instructions', 'composition', 'result' => 'Espace étudiant',
    'corrections', 'exam_copies', 'grade_copy' => 'Corrections',
    'profile' => 'Mon profil',
    default => 'CFRII',
};
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= h(csrf_token()) ?>">
    <title><?= h($title) ?> · CFRII</title>
    <link rel="stylesheet" href="<?= h(asset_url('public/assets/bootstrap/css/bootstrap.min.css')) ?>">
    <style>
        body{background:#f4f6f9}.app-nav{background:#212529}.app-nav .navbar-brand{color:#fff;font-weight:700}
        .app-main{min-height:calc(100vh - 60px)}.card{border:0;box-shadow:0 2px 10px rgba(0,0,0,.06)}
        .required:after{content:" *";color:#dc3545}.stat-card{min-height:115px}.question-card{background:#f8f9fa}
        .timer{font-variant-numeric:tabular-nums;font-weight:700}.table td{vertical-align:middle}
    </style>
</head>
<body>
<?php if ($user): ?>
<nav class="navbar navbar-expand-lg app-nav">
    <div class="container-fluid">
        <a class="navbar-brand d-flex align-items-center gap-2" href="<?= h(url('dashboard')) ?>">
            <img src="<?= h(asset_url('public/images/logo1.png')) ?>" alt="" width="42" height="42" class="rounded-circle bg-white">
            CFRII
        </a>
        <button class="navbar-toggler bg-light" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav" aria-label="Ouvrir le menu">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="mainNav">
            <div class="navbar-nav me-auto">
                <a class="nav-link text-light" href="<?= h(url('dashboard')) ?>">Accueil</a>
                <?php if ($user['role'] === 'admin'): ?>
                    <a class="nav-link text-light" href="<?= h(url('students')) ?>">Étudiants</a>
                    <a class="nav-link text-light" href="<?= h(url('academic')) ?>">Filières & promotions</a>
                    <a class="nav-link text-light" href="<?= h(url('payments')) ?>">Paiements</a>
                    <a class="nav-link text-light" href="<?= h(url('bilan')) ?>">Bilan</a>
                    <a class="nav-link text-light" href="<?= h(url('statistics')) ?>">Statistiques</a>
                <?php endif; ?>
                <?php if (in_array($user['role'], ['admin', 'formateur'], true)): ?>
                    <a class="nav-link text-light" href="<?= h(url('exams')) ?>">Examens</a>
                    <a class="nav-link text-light" href="<?= h(url('corrections')) ?>">Corrections</a>
                <?php endif; ?>
                <?php if ($user['role'] === 'etudiant'): ?>
                    <a class="nav-link text-light" href="<?= h(url('my_exams')) ?>">Mes examens</a>
                <?php endif; ?>
                <?php if (in_array($user['role'], ['admin', 'surveillant'], true)): ?>
                    <a class="nav-link text-light" href="<?= h(url('attendance')) ?>">Présences</a>
                <?php endif; ?>
                <a class="nav-link text-light" href="<?= h(url('profile')) ?>">Mon profil</a>
            </div>
            <span class="navbar-text text-light me-3"><?= h($user['name']) ?> · <?= h(ucfirst($user['role'])) ?></span>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="logout">
                <input type="hidden" name="return_to" value="<?= h(url('dashboard')) ?>">
                <button class="btn btn-outline-light btn-sm">Déconnexion</button>
            </form>
        </div>
    </div>
</nav>
<?php endif; ?>
<main class="container-fluid app-main py-4">
    <?php foreach ($flashes as $flash): ?>
        <div class="alert alert-<?= h($flash['type'] === 'error' ? 'danger' : $flash['type']) ?> alert-dismissible fade show" role="alert">
            <?= h($flash['message']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fermer"></button>
        </div>
    <?php endforeach; ?>
    <?php if (isset($error)): ?>
        <div class="alert alert-danger"><?= h($error) ?></div>
    <?php endif; ?>
    <?php require __DIR__ . '/pages.php'; ?>
</main>
<script src="<?= h(asset_url('public/assets/bootstrap/js/bootstrap.bundle.min.js')) ?>"></script>
</body>
</html>
