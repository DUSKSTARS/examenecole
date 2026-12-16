<?php
declare(strict_types=1);

$returnTo = (string) ($_SERVER['REQUEST_URI'] ?? url($page));

function post_form(string $action, string $returnTo, string $class = '', string $id = '', string $enctype = ''): void
{
    echo '<form method="post" class="' . h($class) . '" id="' . h($id) . '"';
    if ($enctype !== '') {
        echo ' enctype="' . h($enctype) . '"';
    }
    echo '>';
    echo csrf_field();
    echo '<input type="hidden" name="action" value="' . h($action) . '">';
    echo '<input type="hidden" name="return_to" value="' . h($returnTo) . '">';
}

function page_heading(string $title, string $subtitle = ''): void
{
    echo '<div class="mb-4"><h1 class="h3">' . h($title) . '</h1>';
    if ($subtitle !== '') {
        echo '<p class="text-muted mb-0">' . h($subtitle) . '</p>';
    }
    echo '</div>';
}

function status_badge(string $status): string
{
    $class = match ($status) {
        'actif', 'publie', 'corrigee', 'present' => 'success',
        'en_attente', 'brouillon', 'en_cours', 'soumise' => 'warning',
        'suspendu', 'archive', 'termine', 'absent' => 'secondary',
        default => 'info',
    };
    return '<span class="badge text-bg-' . $class . '">' . h(str_replace('_', ' ', ucfirst($status))) . '</span>';
}

function page_login(PDO $db): void
{
    $filieres = all($db, 'SELECT nom FROM filieres WHERE active=1 ORDER BY nom');
    $promotions = all($db, 'SELECT id,nom,annee_academique FROM promotions WHERE active=1 ORDER BY annee_academique DESC');
    ?>
    <div class="row justify-content-center">
        <div class="col-lg-5">
            <div class="text-center mb-4">
                <img
                    src="<?= h(asset_url('public/images/logo1.png')) ?>"
                    alt="Logo du CFRII"
                    width="180"
                    height="180"
                    class="img-fluid"
                    style="object-fit:contain"
                >
            </div>
            <div class="card"><div class="card-body p-4">
                <h1 class="h3 mb-3">Connexion</h1>
                <?php post_form('login', url('dashboard')); ?>
                    <div class="mb-3"><label class="form-label">Adresse courriel</label><input class="form-control" type="email" name="email" required autocomplete="username"></div>
                    <div class="mb-3"><label class="form-label">Mot de passe</label><input class="form-control" type="password" name="password" required autocomplete="current-password"></div>
                    <button class="btn btn-primary w-100">Se connecter</button>
                </form>
                <hr>
                <h2 class="h5">Demande d’inscription étudiante</h2>
                <p class="small text-muted">Le compte sera activé après validation par l’administration.</p>
                <?php post_form('register_student', url('login')); ?>
                    <div class="row g-2">
                        <div class="col-md-6"><label class="form-label">Nom</label><input class="form-control" name="nom" required></div>
                        <div class="col-md-6"><label class="form-label">Prénom</label><input class="form-control" name="prenom" required></div>
                        <div class="col-md-6"><label class="form-label">Date de naissance</label><input class="form-control" type="date" name="date_naissance" required></div>
                        <div class="col-md-6"><label class="form-label">Téléphone</label><input class="form-control" name="telephone"></div>
                        <div class="col-12"><label class="form-label">Courriel</label><input class="form-control" type="email" name="email" required></div>
                        <div class="col-md-6"><label class="form-label">Filière</label><select class="form-select" name="filiere" required><option value="">Choisir</option><?php foreach ($filieres as $f): ?><option><?= h($f['nom']) ?></option><?php endforeach; ?></select></div>
                        <div class="col-md-6"><label class="form-label">Promotion</label><select class="form-select" name="promotion_id"><option value="">À déterminer</option><?php foreach ($promotions as $p): ?><option value="<?= (int) $p['id'] ?>"><?= h($p['nom'] . ' · ' . $p['annee_academique']) ?></option><?php endforeach; ?></select></div>
                        <div class="col-12"><label class="form-label">Classe (facultatif)</label><input class="form-control" name="classe"></div>
                        <div class="col-md-6"><label class="form-label">Mot de passe</label><input class="form-control" type="password" name="password" minlength="8" required></div>
                        <div class="col-md-6"><label class="form-label">Confirmer</label><input class="form-control" type="password" name="password_confirmation" minlength="8" required></div>
                    </div>
                    <button class="btn btn-outline-primary w-100 mt-3">Envoyer la demande</button>
                </form>
            </div></div>
        </div>
    </div>
    <?php
}

function page_dashboard(PDO $db, array $user): void
{
    page_heading('Tableau de bord', 'Bienvenue sur la plateforme de gestion scolaire CFRII.');
    $stats = [];
    if ($user['role'] === 'admin') {
        $stats = [
            'Étudiants' => (int) (one($db, 'SELECT COUNT(*) AS n FROM inscrits')['n'] ?? 0),
            'Filières actives' => (int) (one($db, 'SELECT COUNT(*) AS n FROM filieres WHERE active=1')['n'] ?? 0),
            'Formateurs' => (int) (one($db, 'SELECT COUNT(*) AS n FROM users WHERE role="formateur"')['n'] ?? 0),
            'Examens publiés' => (int) (one($db, 'SELECT COUNT(*) AS n FROM examens WHERE statut="publie"')['n'] ?? 0),
            'Paiements enregistrés' => number_format((int) (one($db, 'SELECT COALESCE(SUM(paye),0) AS n FROM paiements')['n'] ?? 0), 0, ',', ' ') . ' FCFA',
        ];
    } elseif ($user['role'] === 'etudiant') {
        $student = student_for_user($db, $user);
        $filiereId = current_filiere_id($db, $student['filiere']) ?? 0;
        $available = all($db, 'SELECT e.* FROM examens e WHERE e.statut="publie" AND e.filiere_id=? AND (e.promotion_id IS NULL OR e.promotion_id=?) AND (e.cible <> "classe" OR e.classe=?)', [$filiereId, $student['promotion_id'], $student['classe']]);
        $available = array_filter($available, fn ($exam) => exam_is_targeted($db, $exam, $student));
        $stats = [
            'Examens disponibles' => count($available),
            'Compositions effectuées' => (int) (one($db, 'SELECT COUNT(*) AS n FROM compositions WHERE inscrit_id=? AND statut IN ("soumise","corrigee")', [$student['id']])['n'] ?? 0),
            'Résultats publiés' => (int) (one($db, 'SELECT COUNT(*) AS n FROM compositions WHERE inscrit_id=? AND publiee_a IS NOT NULL', [$student['id']])['n'] ?? 0),
        ];
    } elseif ($user['role'] === 'formateur') {
        $stats = [
            'Mes examens' => (int) (one($db, 'SELECT COUNT(*) AS n FROM examens WHERE formateur_id=?', [$user['id']])['n'] ?? 0),
            'Copies à corriger' => (int) (one($db, 'SELECT COUNT(*) AS n FROM compositions c JOIN examens e ON e.id=c.examen_id WHERE e.formateur_id=? AND c.statut="soumise"', [$user['id']])['n'] ?? 0),
            'Résultats publiés' => (int) (one($db, 'SELECT COUNT(*) AS n FROM compositions c JOIN examens e ON e.id=c.examen_id WHERE e.formateur_id=? AND c.publiee_a IS NOT NULL', [$user['id']])['n'] ?? 0),
        ];
    } else {
        $stats = [
            'Étudiants actifs' => (int) (one($db, 'SELECT COUNT(*) AS n FROM inscrits WHERE statut="actif"')['n'] ?? 0),
            'Présences enregistrées aujourd’hui' => (int) (one($db, 'SELECT COUNT(*) AS n FROM presences WHERE date=CURDATE()')['n'] ?? 0),
        ];
    }
    ?>
    <div class="row g-3">
        <?php foreach ($stats as $label => $value): ?>
            <div class="col-sm-6 col-xl-3"><div class="card stat-card"><div class="card-body"><div class="text-muted"><?= h($label) ?></div><div class="fs-3 fw-bold mt-2"><?= h($value) ?></div></div></div></div>
        <?php endforeach; ?>
    </div>
    <?php
}

function page_profile(array $user, string $returnTo): void
{
    page_heading('Mon profil');
    post_form('profile', $returnTo);
    ?>
        <div class="card"><div class="card-body row g-3">
            <div class="col-md-6"><label class="form-label">Nom complet</label><input class="form-control" name="name" value="<?= h($user['name']) ?>" required></div>
            <div class="col-md-6"><label class="form-label">Courriel</label><input class="form-control" type="email" name="email" value="<?= h($user['email']) ?>" required></div>
            <div class="col-md-6"><label class="form-label">Nouveau mot de passe (facultatif)</label><input class="form-control" type="password" name="password" minlength="8"></div>
            <div class="col-md-6"><label class="form-label">Confirmer le mot de passe</label><input class="form-control" type="password" name="password_confirmation" minlength="8"></div>
            <div class="col-12"><button class="btn btn-primary">Enregistrer</button></div>
        </div></form>
    <?php
}

function page_students(PDO $db, array $user, string $returnTo, ?array $editing = null): void
{
    require_role($user, ['admin']);
    $query = trim((string) ($_GET['q'] ?? ''));
    $parameters = [];
    $sql = 'SELECT i.*,p.nom AS promotion_nom,u.id AS account_id FROM inscrits i LEFT JOIN promotions p ON p.id=i.promotion_id LEFT JOIN users u ON u.inscrit_id=i.id';
    if ($query !== '') {
        $sql .= ' WHERE i.nom LIKE ? OR i.prenom LIKE ? OR i.email LIKE ? OR i.matricule LIKE ? OR i.filiere LIKE ?';
        $like = '%' . $query . '%';
        $parameters = [$like, $like, $like, $like, $like];
    }
    $sql .= ' ORDER BY i.nom,i.prenom LIMIT 200';
    $students = all($db, $sql, $parameters);
    $filieres = all($db, 'SELECT nom FROM filieres WHERE active=1 ORDER BY nom');
    $promotions = all($db, 'SELECT id,nom,annee_academique FROM promotions WHERE active=1 ORDER BY annee_academique DESC');
    page_heading('Gestion des étudiants', 'Dossiers, accès étudiants, recherche et import CSV.');
    ?>
    <div class="row g-4">
        <div class="col-xl-4">
            <div class="card"><div class="card-body">
                <h2 class="h5"><?= $editing ? 'Modifier le dossier' : 'Créer un étudiant' ?></h2>
                <?php post_form($editing ? 'student_update' : 'student_create', $returnTo); ?>
                    <?php if ($editing): ?><input type="hidden" name="inscrit_id" value="<?= (int) $editing['id'] ?>"><?php endif; ?>
                    <div class="row g-2">
                        <div class="col-6"><label class="form-label">Nom</label><input class="form-control" name="nom" value="<?= h($editing['nom'] ?? '') ?>" required></div>
                        <div class="col-6"><label class="form-label">Prénom</label><input class="form-control" name="prenom" value="<?= h($editing['prenom'] ?? '') ?>" required></div>
                        <div class="col-6"><label class="form-label">Naissance</label><input class="form-control" type="date" name="date_naissance" value="<?= h($editing['date_naissance'] ?? '') ?>" required></div>
                        <div class="col-6"><label class="form-label">Téléphone</label><input class="form-control" name="telephone" value="<?= h($editing['telephone'] ?? '') ?>"></div>
                        <div class="col-12"><label class="form-label">Courriel</label><input class="form-control" type="email" name="email" value="<?= h($editing['email'] ?? '') ?>" required></div>
                        <div class="col-12"><label class="form-label">Filière</label><select class="form-select" name="filiere" required><option value="">Choisir</option><?php foreach ($filieres as $f): ?><option value="<?= h($f['nom']) ?>" <?= ($editing['filiere'] ?? '') === $f['nom'] ? 'selected' : '' ?>><?= h($f['nom']) ?></option><?php endforeach; ?></select></div>
                        <div class="col-6"><label class="form-label">Promotion</label><select class="form-select" name="promotion_id"><option value="">Aucune</option><?php foreach ($promotions as $p): ?><option value="<?= (int) $p['id'] ?>" <?= (string) ($editing['promotion_id'] ?? '') === (string) $p['id'] ? 'selected' : '' ?>><?= h($p['nom'] . ' · ' . $p['annee_academique']) ?></option><?php endforeach; ?></select></div>
                        <div class="col-6"><label class="form-label">Classe</label><input class="form-control" name="classe" value="<?= h($editing['classe'] ?? '') ?>"></div>
                        <?php if ($editing): ?>
                            <div class="col-12"><label class="form-label">Statut</label><select class="form-select" name="statut"><?php foreach (['actif','en_attente','suspendu','archive'] as $status): ?><option value="<?= $status ?>" <?= ($editing['statut'] ?? '') === $status ? 'selected' : '' ?>><?= h(ucfirst(str_replace('_',' ',$status))) ?></option><?php endforeach; ?></select></div>
                        <?php else: ?>
                            <div class="col-12"><label class="form-label">Premier paiement (FCFA)</label><input class="form-control" type="number" min="0" name="montant_paye" value="0" required></div>
                        <?php endif; ?>
                        <div class="col-12"><label class="form-label">Mot de passe <?= $editing ? '(laisser vide pour ne pas changer)' : '' ?></label><input class="form-control" type="password" name="password" <?= $editing ? '' : 'required' ?> minlength="8"></div>
                    </div>
                    <button class="btn btn-primary mt-3"><?= $editing ? 'Enregistrer' : 'Créer le dossier' ?></button>
                    <?php if ($editing): ?><a class="btn btn-outline-secondary mt-3" href="<?= h(url('students')) ?>">Annuler</a><?php endif; ?>
                </form>
                <hr>
                <h3 class="h6">Importer un CSV</h3>
                <p class="small text-muted">En-têtes requis : nom, prenom, date_naissance, filiere. Délimiteur virgule ou point-virgule.</p>
                <?php post_form('student_import', $returnTo, '', '', 'multipart/form-data'); ?>
                    <input class="form-control mb-2" type="file" name="fichier" accept=".csv,.txt" required>
                    <button class="btn btn-outline-primary">Importer</button>
                </form>
            </div></div>
        </div>
        <div class="col-xl-8">
            <div class="card"><div class="card-body">
                <form method="get" class="input-group mb-3"><input type="hidden" name="page" value="students"><input class="form-control" name="q" value="<?= h($query) ?>" placeholder="Rechercher un étudiant"><button class="btn btn-outline-secondary">Rechercher</button></form>
                <div class="table-responsive"><table class="table table-sm table-striped">
                    <thead><tr><th>Étudiant</th><th>Matricule</th><th>Filière / promotion</th><th>Statut</th><th></th></tr></thead><tbody>
                    <?php foreach ($students as $student): ?>
                        <tr><td><?= h($student['prenom'] . ' ' . $student['nom']) ?><br><small><?= h($student['email']) ?></small></td>
                            <td><?= h($student['matricule']) ?></td><td><?= h($student['filiere']) ?><br><small><?= h($student['promotion_nom'] ?? '—') ?></small></td>
                            <td><?= status_badge($student['statut']) ?></td>
                            <td><a class="btn btn-sm btn-outline-primary" href="<?= h(url('student_edit', ['id' => $student['id']])) ?>">Modifier</a></td></tr>
                    <?php endforeach; ?>
                    <?php if (!$students): ?><tr><td colspan="5" class="text-center text-muted">Aucun étudiant.</td></tr><?php endif; ?>
                    </tbody>
                </table></div>
            </div></div>
        </div>
    </div>
    <?php
}

function page_academic(PDO $db, array $user, string $returnTo): void
{
    require_role($user, ['admin']);
    $filieres = all($db, 'SELECT * FROM filieres ORDER BY nom');
    $promotions = all($db, 'SELECT p.*, (SELECT COUNT(*) FROM inscrits i WHERE i.promotion_id=p.id) AS students FROM promotions p ORDER BY annee_academique DESC');
    $subjects = all($db, 'SELECT m.*,f.nom AS filiere_nom FROM matieres m JOIN filieres f ON f.id=m.filiere_id ORDER BY f.nom,m.nom');
    $accounts = all($db, 'SELECT id,name,email,role FROM users WHERE role IN ("formateur","surveillant") ORDER BY role,name');
    $teachers = all($db, 'SELECT id,name FROM users WHERE role="formateur" ORDER BY name');
    ?>
    <?php page_heading('Filières, promotions et utilisateurs', 'Organisation des formations, matières et affectations de l’équipe pédagogique.'); ?>
    <div class="row g-4">
        <div class="col-lg-6"><div class="card"><div class="card-body">
            <h2 class="h5">Filières</h2>
            <?php foreach ($filieres as $f): ?>
                <?php post_form('filiere_update', $returnTo, 'border rounded p-2 mb-2'); ?>
                    <input type="hidden" name="filiere_id" value="<?= (int) $f['id'] ?>">
                    <div class="row g-2"><div class="col-md-5"><input class="form-control" name="nom" value="<?= h($f['nom']) ?>" required></div>
                    <div class="col-md-3"><input class="form-control" type="number" name="montant" min="0" value="<?= (int) $f['montant'] ?>" required></div>
                    <div class="col-md-2 form-check pt-2"><input class="form-check-input" type="checkbox" name="active" value="1" <?= $f['active'] ? 'checked' : '' ?>><label class="form-check-label">Active</label></div>
                    <div class="col-md-2"><button class="btn btn-sm btn-outline-primary">Sauver</button></div>
                    <div class="col-12"><input class="form-control" name="description" value="<?= h($f['description']) ?>" placeholder="Description"></div></div>
                </form>
            <?php endforeach; ?>
            <h3 class="h6 mt-3">Ajouter une filière</h3>
            <?php post_form('filiere_create', $returnTo); ?>
                <div class="row g-2"><div class="col"><input class="form-control" name="nom" placeholder="Nom" required></div><div class="col"><input class="form-control" type="number" min="0" name="montant" placeholder="Frais FCFA" required></div><div class="col-auto"><button class="btn btn-primary">Ajouter</button></div><div class="col-12"><textarea class="form-control" name="description" placeholder="Description"></textarea></div></div>
            </form>
        </div></div></div>
        <div class="col-lg-6"><div class="card"><div class="card-body">
            <h2 class="h5">Promotions</h2>
            <?php foreach ($promotions as $p): ?>
                <?php post_form('promotion_update', $returnTo, 'border rounded p-2 mb-2'); ?>
                    <input type="hidden" name="promotion_id" value="<?= (int) $p['id'] ?>">
                    <div class="row g-2"><div class="col"><input class="form-control" name="nom" value="<?= h($p['nom']) ?>" required></div><div class="col"><input class="form-control" name="annee_academique" value="<?= h($p['annee_academique']) ?>" required></div><div class="col-auto"><button class="btn btn-outline-primary">Sauver</button></div></div>
                    <div class="form-check mt-2"><input class="form-check-input" type="checkbox" name="active" value="1" <?= $p['active'] ? 'checked' : '' ?>><label class="form-check-label">Active · <?= (int) $p['students'] ?> étudiant(s)</label></div>
                </form>
            <?php endforeach; ?>
            <h3 class="h6 mt-3">Créer une promotion</h3>
            <?php post_form('promotion_create', $returnTo); ?>
                <div class="row g-2"><div class="col"><input class="form-control" name="nom" placeholder="Nom" required></div><div class="col"><input class="form-control" name="annee_academique" placeholder="2026-2027" required></div><div class="col-auto"><button class="btn btn-primary">Créer</button></div></div>
            </form>
        </div></div></div>
        <div class="col-lg-6"><div class="card"><div class="card-body">
            <h2 class="h5">Matières</h2>
            <?php foreach ($subjects as $m): ?>
                <?php post_form('subject_update', $returnTo, 'border rounded p-2 mb-2'); ?>
                    <input type="hidden" name="matiere_id" value="<?= (int) $m['id'] ?>">
                    <div class="row g-2"><div class="col"><select class="form-select" name="filiere_id"><?php foreach ($filieres as $f): ?><option value="<?= (int) $f['id'] ?>" <?= (int) $f['id'] === (int) $m['filiere_id'] ? 'selected' : '' ?>><?= h($f['nom']) ?></option><?php endforeach; ?></select></div><div class="col"><input class="form-control" name="nom" value="<?= h($m['nom']) ?>" required></div><div class="col-auto"><button class="btn btn-outline-primary">Sauver</button></div><div class="col-12"><input class="form-control" name="description" value="<?= h($m['description']) ?>" placeholder="Description"></div><div class="col-12"><select class="form-select" name="formateurs[]" multiple><?php foreach ($teachers as $teacher): $assigned = one($db, 'SELECT 1 FROM matiere_user WHERE matiere_id=? AND user_id=?', [$m['id'], $teacher['id']]); ?><option value="<?= (int) $teacher['id'] ?>" <?= $assigned ? 'selected' : '' ?>><?= h($teacher['name']) ?></option><?php endforeach; ?></select></div></div>
                </form>
            <?php endforeach; ?>
            <h3 class="h6 mt-3">Ajouter une matière</h3>
            <?php post_form('subject_create', $returnTo); ?>
                <div class="row g-2"><div class="col"><select class="form-select" name="filiere_id" required><?php foreach ($filieres as $f): ?><option value="<?= (int) $f['id'] ?>"><?= h($f['nom']) ?></option><?php endforeach; ?></select></div><div class="col"><input class="form-control" name="nom" placeholder="Nom" required></div><div class="col-auto"><button class="btn btn-primary">Ajouter</button></div><div class="col-12"><textarea class="form-control" name="description" placeholder="Description"></textarea></div><div class="col-12"><select class="form-select" name="formateurs[]" multiple><?php foreach ($teachers as $teacher): ?><option value="<?= (int) $teacher['id'] ?>"><?= h($teacher['name']) ?></option><?php endforeach; ?></select></div></div>
            </form>
        </div></div></div>
        <div class="col-lg-6"><div class="card"><div class="card-body">
            <h2 class="h5">Comptes du personnel</h2>
            <?php foreach ($accounts as $account): ?>
                <div class="d-flex justify-content-between border-bottom py-2"><span><?= h($account['name']) ?> · <?= h($account['email']) ?></span>
                    <?php post_form('role_update', $returnTo, 'd-flex gap-2'); ?><input type="hidden" name="user_id" value="<?= (int) $account['id'] ?>"><select class="form-select form-select-sm" name="role"><option value="formateur" <?= $account['role'] === 'formateur' ? 'selected' : '' ?>>Formateur</option><option value="surveillant" <?= $account['role'] === 'surveillant' ? 'selected' : '' ?>>Surveillant</option></select><button class="btn btn-sm btn-outline-primary">Rôle</button></form>
                </div>
            <?php endforeach; ?>
            <h3 class="h6 mt-3">Créer un compte</h3>
            <?php post_form('account_create', $returnTo); ?>
                <div class="row g-2"><div class="col-md-6"><input class="form-control" name="name" placeholder="Nom complet" required></div><div class="col-md-6"><input class="form-control" type="email" name="email" placeholder="Courriel" required></div><div class="col-md-6"><input class="form-control" type="password" name="password" minlength="8" placeholder="Mot de passe" required></div><div class="col-md-6"><select class="form-select" name="role"><option value="formateur">Formateur</option><option value="surveillant">Surveillant</option></select></div><div class="col-12"><select class="form-select" name="filieres[]" multiple><?php foreach ($filieres as $f): ?><option value="<?= (int) $f['id'] ?>"><?= h($f['nom']) ?></option><?php endforeach; ?></select></div></div>
                <button class="btn btn-primary mt-2">Créer le compte</button>
            </form>
        </div></div></div>
    </div>
    <?php
}

function page_payments(PDO $db, array $user, string $returnTo): void
{
    require_role($user, ['admin']);
    $students = all($db, 'SELECT i.*, f.montant AS total FROM inscrits i LEFT JOIN filieres f ON f.nom=i.filiere ORDER BY i.nom,i.prenom');
    $payments = all($db, 'SELECT p.*,i.nom,i.prenom,i.matricule FROM paiements p JOIN inscrits i ON i.id=p.inscrit_id ORDER BY p.created_at DESC,p.id DESC LIMIT 100');
    page_heading('Paiements', 'Enregistre les versements et consulte les reçus.');
    ?>
    <div class="row g-4">
        <div class="col-lg-4"><div class="card"><div class="card-body"><h2 class="h5">Nouveau versement</h2>
            <?php post_form('payment', $returnTo); ?>
                <div class="mb-3"><label class="form-label">Étudiant</label><select class="form-select" name="inscrit_id" required><option value="">Choisir</option><?php foreach ($students as $s): ?><option value="<?= (int) $s['id'] ?>"><?= h($s['prenom'] . ' ' . $s['nom'] . ' · ' . number_format(max(0,(int) $s['total']-(int) $s['montant_paye']),0,',',' ') . ' FCFA restant') ?></option><?php endforeach; ?></select></div>
                <div class="mb-3"><label class="form-label">Montant (FCFA)</label><input class="form-control" name="paye" type="number" min="1" required></div>
                <button class="btn btn-primary">Enregistrer</button>
            </form>
        </div></div></div>
        <div class="col-lg-8"><div class="card"><div class="card-body"><h2 class="h5">Historique récent</h2><div class="table-responsive"><table class="table table-striped"><thead><tr><th>Date</th><th>Étudiant</th><th>Montant</th><th>Reste</th><th>Reçu</th></tr></thead><tbody>
            <?php foreach ($payments as $p): ?><tr><td><?= h($p['created_at']) ?></td><td><?= h($p['prenom'].' '.$p['nom']) ?><br><small><?= h($p['matricule']) ?></small></td><td><?= h(number_format((int) $p['paye'],0,',',' ')) ?> FCFA</td><td><?= h(number_format((int) $p['reste'],0,',',' ')) ?> FCFA</td><td><a class="btn btn-sm btn-outline-secondary" href="<?= h(url('receipt_pdf',['id'=>$p['inscrit_id']])) ?>">PDF</a></td></tr><?php endforeach; ?>
            </tbody></table></div></div></div></div>
    </div>
    <?php
}

function page_bilan(PDO $db, array $user): void
{
    require_role($user, ['admin']);
    $month = (string) ($_GET['mois'] ?? '');
    $filiere = (string) ($_GET['filiere'] ?? '');
    $conditions = [];
    $parameters = [];
    if ($filiere !== '') {
        $conditions[] = 'i.filiere=?';
        $parameters[] = $filiere;
    }
    if ($month !== '' && preg_match('/^\d{4}-\d{2}$/', $month)) {
        $conditions[] = 'DATE_FORMAT(i.created_at,"%Y-%m")=?';
        $parameters[] = $month;
    }
    $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
    $students = all($db, "SELECT i.*,f.montant AS total FROM inscrits i LEFT JOIN filieres f ON f.nom=i.filiere {$where} ORDER BY i.created_at DESC", $parameters);
    $total = array_sum(array_map(static fn ($student) => (int) $student['montant_paye'], $students));
    $filieres = all($db, 'SELECT DISTINCT filiere FROM inscrits ORDER BY filiere');
    page_heading('Bilan financier', 'Suivi des inscriptions et des montants encaissés.');
    ?>
    <div class="card mb-3"><div class="card-body"><form method="get" class="row g-2"><input type="hidden" name="page" value="bilan"><div class="col-md-4"><label class="form-label">Mois</label><input class="form-control" type="month" name="mois" value="<?= h($month) ?>"></div><div class="col-md-4"><label class="form-label">Filière</label><select class="form-select" name="filiere"><option value="">Toutes</option><?php foreach ($filieres as $f): ?><option <?= $filiere===$f['filiere']?'selected':'' ?>><?= h($f['filiere']) ?></option><?php endforeach; ?></select></div><div class="col-md-4 align-self-end"><button class="btn btn-primary">Filtrer</button></div></form></div></div>
    <div class="alert alert-info">Total payé pour la sélection : <strong><?= h(number_format($total,0,',',' ')) ?> FCFA</strong></div>
    <div class="card"><div class="card-body table-responsive"><table class="table table-striped"><thead><tr><th>Date</th><th>Étudiant</th><th>Filière</th><th>Payé</th><th>Reste</th></tr></thead><tbody>
        <?php foreach ($students as $s): ?><tr><td><?= h($s['created_at']) ?></td><td><?= h($s['prenom'].' '.$s['nom']) ?></td><td><?= h($s['filiere']) ?></td><td><?= h(number_format((int)$s['montant_paye'],0,',',' ')) ?></td><td><?= h(number_format(max(0,(int)($s['total']??0)-(int)$s['montant_paye']),0,',',' ')) ?></td></tr><?php endforeach; ?>
    </tbody></table></div></div>
    <?php
}

function page_attendance(PDO $db, array $user, string $returnTo): void
{
    require_role($user, ['admin','surveillant']);
    $promotions = all($db, 'SELECT id,nom,annee_academique FROM promotions WHERE active=1 ORDER BY annee_academique DESC,nom');
    $exams = all($db, 'SELECT id,titre,ouvre_a FROM examens WHERE statut IN ("publie","termine") ORDER BY ouvre_a DESC');
    $promotionId = filter_var($_GET['promotion_id'] ?? null, FILTER_VALIDATE_INT);
    $promotionId = $promotionId === false ? 0 : (int) $promotionId;
    $selectedPromotion = $promotionId > 0
        ? one($db, 'SELECT id,nom,annee_academique FROM promotions WHERE id=? AND active=1', [$promotionId])
        : null;
    if ($promotionId > 0 && !$selectedPromotion) {
        throw new HttpException('Promotion introuvable ou inactive.', 404);
    }

    $examSelection = trim((string) ($_GET['examen_id'] ?? ''));
    $selectedExamId = null;
    $selectedExam = null;
    if ($examSelection !== '' && $examSelection !== 'general') {
        $selectedExamId = filter_var($examSelection, FILTER_VALIDATE_INT);
        if ($selectedExamId === false || $selectedExamId < 1) {
            throw new HttpException('Épreuve invalide.');
        }
        $selectedExam = one(
            $db,
            'SELECT * FROM examens WHERE id=? AND statut IN ("publie","termine")',
            [$selectedExamId]
        );
        if (!$selectedExam) {
            throw new HttpException('Épreuve introuvable ou indisponible.', 404);
        }
        $selectedExamId = (int) $selectedExamId;
    }

    $selectionReady = $selectedPromotion && $examSelection !== '';
    $students = $selectionReady ? attendance_candidates($db, $promotionId, $selectedExam) : [];
    $existingByStudent = [];
    if ($students) {
        $studentIds = array_map(static fn (array $student): int => (int) $student['id'], $students);
        $placeholders = implode(',', array_fill(0, count($studentIds), '?'));
        $existingRows = all(
            $db,
            'SELECT p.inscrit_id,p.statut,p.incident
             FROM presences p
             JOIN (
                 SELECT inscrit_id,MAX(id) AS id
                 FROM presences
                 WHERE examen_id <=> ? AND inscrit_id IN (' . $placeholders . ')
                 GROUP BY inscrit_id
             ) latest_presence ON latest_presence.id=p.id',
            array_merge([$selectedExamId], $studentIds)
        );
        foreach ($existingRows as $presence) {
            $existingByStudent[(int) $presence['inscrit_id']] = $presence;
        }
    }
    $rows = all($db, 'SELECT p.*,i.nom,i.prenom,i.matricule,e.titre,u.name AS surveillant FROM presences p JOIN inscrits i ON i.id=p.inscrit_id LEFT JOIN examens e ON e.id=p.examen_id LEFT JOIN users u ON u.id=p.user_id ORDER BY p.date DESC,p.heure DESC LIMIT 100');
    page_heading('Présences et incidents', 'Choisis une promotion et une épreuve pour afficher puis enregistrer les présences.');
    ?>
    <div class="card mb-4"><div class="card-body"><h2 class="h5">Sélectionner le groupe</h2>
        <form method="get" class="row g-3 align-items-end">
            <input type="hidden" name="page" value="attendance">
            <div class="col-md-5"><label class="form-label" for="attendance-exam">Épreuve</label><select class="form-select" id="attendance-exam" name="examen_id" required>
                <option value="">Choisir une épreuve</option>
                <option value="general" <?= $examSelection==='general'?'selected':''?>>Présence générale (sans épreuve)</option>
                <?php foreach($exams as $exam):?><option value="<?= (int)$exam['id']?>" <?= $examSelection===(string)$exam['id']?'selected':''?>><?= h($exam['titre'].' · '.$exam['ouvre_a'])?></option><?php endforeach;?>
            </select></div>
            <div class="col-md-5"><label class="form-label" for="attendance-promotion">Promotion</label><select class="form-select" id="attendance-promotion" name="promotion_id" required>
                <option value="">Choisir une promotion</option>
                <?php foreach($promotions as $promotion):?><option value="<?= (int)$promotion['id']?>" <?= $promotionId===(int)$promotion['id']?'selected':''?>><?= h($promotion['nom'].' · '.$promotion['annee_academique'])?></option><?php endforeach;?>
            </select></div>
            <div class="col-md-2"><button class="btn btn-primary w-100">Afficher la liste</button></div>
        </form>
    </div></div>
    <?php if($selectionReady):?>
        <div class="card mb-4"><div class="card-body">
            <h2 class="h5">Liste des étudiants</h2>
            <p class="text-muted"><?= h($selectedExam['titre']??'Présence générale')?> · <?= h($selectedPromotion['nom'].' · '.$selectedPromotion['annee_academique'])?>. Coche la case pour un étudiant présent ; laisse-la décochée pour un étudiant absent.</p>
            <?php if($students):?>
                <?php post_form('attendance',$returnTo); ?>
                    <input type="hidden" name="examen_id" value="<?= h($examSelection)?>">
                    <input type="hidden" name="promotion_id" value="<?= $promotionId?>">
                    <div class="table-responsive"><table class="table table-striped align-middle"><thead><tr><th>Étudiant</th><th>Présence</th><th>Incident (facultatif)</th></tr></thead><tbody>
                        <?php foreach($students as $student):$presence=$existingByStudent[(int)$student['id']]??null;?>
                            <tr><td><?= h($student['prenom'].' '.$student['nom'])?><br><small><?= h($student['matricule'])?></small></td>
                                <td><div class="form-check"><input class="form-check-input" type="checkbox" name="present[]" value="<?= (int)$student['id']?>" id="present-<?= (int)$student['id']?>" <?= !$presence||$presence['statut']==='present'?'checked':''?>><label class="form-check-label" for="present-<?= (int)$student['id']?>">Présent</label></div></td>
                                <td><input class="form-control" name="incidents[<?= (int)$student['id']?>]" value="<?= h($presence['incident']??'')?>" maxlength="2000" aria-label="Incident pour <?= h($student['prenom'].' '.$student['nom'])?>"></td></tr>
                        <?php endforeach;?>
                    </tbody></table></div>
                    <button class="btn btn-primary">Enregistrer les présences</button>
                </form>
            <?php else:?>
                <div class="alert alert-info mb-0">Aucun étudiant actif de cette promotion n’est ciblé par la sélection.</div>
            <?php endif;?>
        </div></div>
    <?php endif;?>
    <div class="card"><div class="card-body"><h2 class="h5">Historique récent</h2><div class="table-responsive"><table class="table table-sm table-striped"><thead><tr><th>Date/heure</th><th>Étudiant</th><th>Épreuve</th><th>Statut</th><th>Incident</th><th>Surveillant</th></tr></thead><tbody>
            <?php foreach($rows as $r):?><tr><td><?= h($r['date'].' '.$r['heure'])?></td><td><?= h($r['prenom'].' '.$r['nom'])?></td><td><?= h($r['titre']??'Générale')?></td><td><?= status_badge($r['statut'])?></td><td><?= h($r['incident'])?></td><td><?= h($r['surveillant'])?></td></tr><?php endforeach;?>
        </tbody></table></div></div></div>
    <?php
}

function page_exams(PDO $db, array $user): void
{
    $parameters = [];
    $sql = 'SELECT e.*,f.nom AS filiere_nom,p.nom AS promotion_nom,m.nom AS matiere_nom,u.name AS formateur,
            (SELECT COUNT(*) FROM questions q WHERE q.examen_id=e.id) AS questions_count,
            (SELECT COUNT(*) FROM compositions c WHERE c.examen_id=e.id) AS compositions_count
            FROM examens e JOIN filieres f ON f.id=e.filiere_id LEFT JOIN promotions p ON p.id=e.promotion_id
            LEFT JOIN matieres m ON m.id=e.matiere_id JOIN users u ON u.id=e.formateur_id';
    if ($user['role'] !== 'admin') {
        $sql .= ' WHERE e.formateur_id=?';
        $parameters[] = $user['id'];
    }
    $exams = all($db, $sql . ' ORDER BY e.created_at DESC', $parameters);
    page_heading('Examens', 'Création, programmation, ciblage et suivi des épreuves.');
    ?>
    <p><a class="btn btn-primary" href="<?= h(url('exam_form')) ?>">Créer une épreuve</a></p>
    <div class="card"><div class="card-body table-responsive"><table class="table table-striped"><thead><tr><th>Épreuve</th><th>Filière / matière</th><th>Dates</th><th>État</th><th>Questions / copies</th><th></th></tr></thead><tbody>
        <?php foreach($exams as $exam):?><tr><td><?= h($exam['titre'])?><br><small><?= h($exam['formateur'])?></small></td><td><?= h($exam['filiere_nom'])?><br><small><?= h($exam['matiere_nom']??'')?></small></td><td><?= h($exam['ouvre_a'])?><br><?= h($exam['ferme_a'])?></td><td><?= status_badge($exam['statut'])?></td><td><?= (int)$exam['questions_count']?> / <?= (int)$exam['compositions_count']?></td><td><a class="btn btn-sm btn-outline-primary" href="<?= h(url('exam_show',['id'=>$exam['id']])) ?>">Ouvrir</a></td></tr><?php endforeach;?>
        <?php if(!$exams):?><tr><td colspan="6" class="text-muted text-center">Aucune épreuve.</td></tr><?php endif;?>
    </tbody></table></div></div>
    <?php
}

function page_exam_form(PDO $db, array $user, string $returnTo, ?array $exam): void
{
    require_role($user, ['admin','formateur']);
    $filieres = $user['role'] === 'admin'
        ? all($db, 'SELECT * FROM filieres WHERE active=1 ORDER BY nom')
        : all($db, 'SELECT f.* FROM filieres f JOIN filiere_user fu ON fu.filiere_id=f.id WHERE fu.user_id=? AND f.active=1 ORDER BY f.nom', [$user['id']]);
    $promotions = all($db, 'SELECT * FROM promotions WHERE active=1 ORDER BY annee_academique DESC');
    $subjects = all($db, 'SELECT * FROM matieres ORDER BY nom');
    $students = all($db, 'SELECT * FROM inscrits WHERE statut="actif" ORDER BY nom,prenom');
    $teachers = $user['role'] === 'admin' ? all($db, 'SELECT id,name FROM users WHERE role="formateur" ORDER BY name') : [];
    $questions = $exam ? all($db, 'SELECT * FROM questions WHERE examen_id=? ORDER BY ordre,id', [$exam['id']]) : [];
    $selectedStudents = $exam ? array_column(all($db, 'SELECT inscrit_id FROM examen_inscrit WHERE examen_id=?', [$exam['id']]), 'inscrit_id') : [];
    $types = ['choix_unique'=>'QCM – choix unique','choix_multiple'=>'QCM – choix multiples','vrai_faux'=>'Vrai ou faux','reponse_courte'=>'Réponse courte','developpement'=>'Développement','pratique'=>'Travail pratique','depot_fichier'=>'Dépôt de fichier','association'=>'Association','classement'=>'Classement'];
    page_heading($exam ? 'Modifier le brouillon' : 'Créer une épreuve', 'Les réponses correctes restent privées jusqu’à la publication autorisée des résultats.');
    ?>
    <?php post_form($exam ? 'exam_update' : 'exam_create', $returnTo, '', 'exam-form', 'multipart/form-data'); ?>
        <?php if ($exam): ?><input type="hidden" name="examen_id" value="<?= (int)$exam['id']?>"><?php endif;?>
        <section class="card mb-3"><div class="card-body"><h2 class="h5">Informations générales</h2><div class="row g-3">
            <div class="col-md-8"><label class="form-label">Titre</label><input class="form-control" name="titre" value="<?= h($exam['titre']??'')?>" required></div>
            <div class="col-md-4"><label class="form-label">Type</label><select class="form-select" name="type"><?php foreach(['theorique'=>'Théorique','pratique'=>'Pratique','mixte'=>'Mixte'] as $key=>$label):?><option value="<?= $key?>" <?= ($exam['type']??'theorique')===$key?'selected':''?>><?= h($label)?></option><?php endforeach;?></select></div>
            <div class="col-md-4"><label class="form-label">Filière</label><select class="form-select" name="filiere_id" required><?php foreach($filieres as $f):?><option value="<?= (int)$f['id']?>" <?= (int)($exam['filiere_id']??0)===(int)$f['id']?'selected':''?>><?= h($f['nom'])?></option><?php endforeach;?></select></div>
            <div class="col-md-4"><label class="form-label">Promotion</label><select class="form-select" name="promotion_id"><option value="">Toutes</option><?php foreach($promotions as $p):?><option value="<?= (int)$p['id']?>" <?= (int)($exam['promotion_id']??0)===(int)$p['id']?'selected':''?>><?= h($p['nom'].' · '.$p['annee_academique'])?></option><?php endforeach;?></select></div>
            <div class="col-md-4"><label class="form-label">Matière</label><select class="form-select" name="matiere_id"><option value="">Aucune</option><?php foreach($subjects as $m):?><option value="<?= (int)$m['id']?>" <?= (int)($exam['matiere_id']??0)===(int)$m['id']?'selected':''?>><?= h($m['nom'])?></option><?php endforeach;?></select></div>
            <?php if($user['role']==='admin'):?><div class="col-md-6"><label class="form-label">Formateur responsable</label><select class="form-select" name="formateur_id"><option value="">Moi-même</option><?php foreach($teachers as $t):?><option value="<?= (int)$t['id']?>" <?= (int)($exam['formateur_id']??0)===(int)$t['id']?'selected':''?>><?= h($t['name'])?></option><?php endforeach;?></select></div><?php endif;?>
            <div class="col-12"><label class="form-label">Consignes</label><textarea class="form-control" name="instructions" rows="2"><?= h($exam['instructions']??'')?></textarea></div>
            <div class="col-md-3"><label class="form-label">Ouverture</label><input class="form-control" type="datetime-local" name="ouvre_a" value="<?= h(isset($exam['ouvre_a'])?date('Y-m-d\TH:i',strtotime($exam['ouvre_a'])):'')?>" required></div>
            <div class="col-md-3"><label class="form-label">Fermeture</label><input class="form-control" type="datetime-local" name="ferme_a" value="<?= h(isset($exam['ferme_a'])?date('Y-m-d\TH:i',strtotime($exam['ferme_a'])):'')?>" required></div>
            <div class="col-md-2"><label class="form-label">Durée min.</label><input class="form-control" type="number" min="1" max="600" name="duree_minutes" value="<?= h($exam['duree_minutes']??60)?>" required></div>
            <div class="col-md-2"><label class="form-label">Note max.</label><input class="form-control" type="number" min="0.01" step=".01" name="note_maximale" value="<?= h($exam['note_maximale']??20)?>" required></div>
            <div class="col-md-2"><label class="form-label">Coefficient</label><input class="form-control" type="number" min=".01" step=".01" name="coefficient" value="<?= h($exam['coefficient']??1)?>" required></div>
            <div class="col-md-3"><label class="form-label">Note de réussite</label><input class="form-control" type="number" min="0" step=".01" name="note_reussite" value="<?= h($exam['note_reussite']??'')?>"></div>
            <div class="col-md-3"><label class="form-label">Tentatives max.</label><input class="form-control" type="number" min="1" max="10" name="tentatives_max" value="<?= h($exam['tentatives_max']??1)?>"></div>
            <div class="col-md-3"><label class="form-label">Cible</label><select class="form-select" name="cible" id="target-select"><?php foreach(['promotion'=>'Promotion','classe'=>'Classe','individus'=>'Étudiants sélectionnés'] as $key=>$label):?><option value="<?= $key?>" <?= ($exam['cible']??'promotion')===$key?'selected':''?>><?= h($label)?></option><?php endforeach;?></select></div>
            <div class="col-md-3"><label class="form-label">Classe si ciblée</label><input class="form-control" name="classe" value="<?= h($exam['classe']??'')?>"></div>
            <div class="col-12"><label class="form-label">Étudiants concernés (ciblage individuel)</label><select class="form-select" name="etudiants[]" multiple size="5"><?php foreach($students as $s):?><option value="<?= (int)$s['id']?>" <?= in_array((string)$s['id'],array_map('strval',$selectedStudents),true)?'selected':''?>><?= h($s['matricule'].' · '.$s['prenom'].' '.$s['nom'].' ('.$s['filiere'].')')?></option><?php endforeach;?></select></div>
            <?php foreach(['melanger_questions'=>'Mélanger les questions','melanger_choix'=>'Mélanger les choix','retour_questions'=>'Autoriser le retour','afficher_note'=>'Afficher la note après correction','afficher_correction'=>'Afficher les réponses correctes'] as $key=>$label):?><div class="col-md-4"><div class="form-check"><input class="form-check-input" type="checkbox" name="<?= $key?>" value="1" <?= !empty($exam[$key])||(!$exam&&$key==='retour_questions')?'checked':''?>><label class="form-check-label"><?= h($label)?></label></div></div><?php endforeach;?>
        </div></div></section>
        <section class="card mb-3"><div class="card-body"><div class="d-flex justify-content-between mb-3"><div><h2 class="h5">Questions</h2><small class="text-muted">Les champs de réponse s’adaptent au type de question choisi.</small></div><button type="button" class="btn btn-outline-primary" id="add-question">Ajouter une question</button></div>
            <div id="questions"><?php foreach($questions as $i=>$q): $options=json_decode((string)$q['options'],true)?:[]; $expected=json_decode((string)$q['reponse_attendue'],true);?><div class="question-card border rounded p-3 mb-3"><div class="d-flex justify-content-between"><strong>Question <?= $i+1?></strong><button class="btn btn-sm btn-outline-danger remove-question" type="button">Retirer</button></div>
                <input type="hidden" name="questions[<?= $i?>][id]" value="<?= (int)$q['id']?>">
                <div class="row g-2"><div class="col-md-4"><label class="form-label">Type</label><select class="form-select" name="questions[<?= $i?>][type]"><?php foreach($types as $key=>$label):?><option value="<?= $key?>" <?= $q['type']===$key?'selected':''?>><?= h($label)?></option><?php endforeach;?></select></div>
                <div class="col-md-2"><label class="form-label">Points</label><input class="form-control" type="number" min=".01" step=".01" name="questions[<?= $i?>][points]" value="<?= h($q['points'])?>" required></div>
                <div class="col-12"><label class="form-label">Énoncé</label><textarea class="form-control" name="questions[<?= $i?>][enonce]" required><?= h($q['enonce'])?></textarea></div>
                <div class="col-12"><label class="form-label">Consigne particulière</label><input class="form-control" name="questions[<?= $i?>][consigne]" value="<?= h($q['consigne'])?>"></div>
                <div class="col-12 question-editor"></div>
                <textarea class="d-none" name="questions[<?= $i?>][options]" data-role="options"><?= h(implode("\n",$options))?></textarea>
                <textarea class="d-none" name="questions[<?= $i?>][reponse_attendue]" data-role="expected"><?= h(is_array($expected)?implode("\n",$expected):(string)$expected)?></textarea>
                <div class="col-md-6"><label class="form-label">Document joint</label><input class="form-control" type="file" name="questions[<?= $i?>][fichier]" accept=".pdf,.doc,.docx,.png,.jpg,.jpeg,.txt"><?php if($q['fichier']):?><a href="<?= h(url('question_file',['id'=>$q['id']]))?>">Télécharger le document actuel</a><?php endif;?></div></div></div><?php endforeach;?></div>
        </div></section>
        <button class="btn btn-primary btn-lg"><?= $exam?'Enregistrer le brouillon':'Créer le brouillon'?></button> <a class="btn btn-outline-secondary btn-lg" href="<?= h(url('exams'))?>">Annuler</a>
    </form>
    <template id="question-template"><div class="question-card border rounded p-3 mb-3"><div class="d-flex justify-content-between"><strong>Question</strong><button class="btn btn-sm btn-outline-danger remove-question" type="button">Retirer</button></div><div class="row g-2">
        <div class="col-md-4"><label class="form-label">Type</label><select class="form-select" data-field="type"><?php foreach($types as $key=>$label):?><option value="<?= $key?>"><?= h($label)?></option><?php endforeach;?></select></div>
        <div class="col-md-2"><label class="form-label">Points</label><input class="form-control" type="number" min=".01" step=".01" data-field="points" required></div>
        <div class="col-12"><label class="form-label">Énoncé</label><textarea class="form-control" data-field="enonce" required></textarea></div>
        <div class="col-12"><label class="form-label">Consigne particulière</label><input class="form-control" data-field="consigne"></div>
        <div class="col-12 question-editor"></div>
        <textarea class="d-none" data-field="options" data-role="options"></textarea>
        <textarea class="d-none" data-field="reponse_attendue" data-role="expected"></textarea>
        <div class="col-md-6"><label class="form-label">Document joint</label><input class="form-control" type="file" data-field="fichier" accept=".pdf,.doc,.docx,.png,.jpg,.jpeg,.txt"></div>
    </div></div></template>
    <script>
    (()=>{const box=document.getElementById('questions'),template=document.getElementById('question-template');let index=<?= count($questions)?>,editorId=0;
    const make=(tag,classes,text)=>{const element=document.createElement(tag);if(classes)element.className=classes;if(text)element.textContent=text;return element};
    function lines(value){return value.split(/\r\n|\r|\n/).map(item=>item.trim()).filter(Boolean)}
    function bind(card){
        card.querySelector('.remove-question').addEventListener('click',()=>card.remove());
        const type=card.querySelector('[name$="[type]"]');
        type.addEventListener('change',()=>renderEditor(card));
        renderEditor(card);
    }
    function renderEditor(card,choiceValues,selectedValues){
        const editor=card.querySelector('.question-editor'),optionsField=card.querySelector('[data-role="options"]'),expectedField=card.querySelector('[data-role="expected"]');
        const type=card.querySelector('[name$="[type]"]').value;
        const options=choiceValues||lines(optionsField.value),expected=selectedValues||lines(expectedField.value);
        editor.replaceChildren();
        if(type==='choix_unique'||type==='choix_multiple'){
            const heading=make('div','col-12 mb-2');
            const countLabel=make('label','form-label','Nombre de choix');
            const count=document.createElement('input');count.type='number';count.min='2';count.value=Math.max(options.length,options.length?2:4);count.className='form-control';count.style.maxWidth='10rem';
            countLabel.appendChild(count);heading.appendChild(countLabel);
            heading.appendChild(make('div','form-text',type==='choix_unique'?'Saisis les choix puis sélectionne le cercle de la bonne réponse.':'Saisis les choix puis coche toutes les bonnes réponses.'));
            editor.appendChild(heading);
            const choiceList=make('div','row g-2');
            const answerLabel=type==='choix_unique'?'Bonne réponse':'Réponses correctes';
            const radioName='correct-choice-'+(++editorId);
            options.length=Math.max(2,Math.min(options.length||4,parseInt(count.value,10)));
            while(options.length<parseInt(count.value,10))options.push('');
            optionsField.value=options.join('\n');
            function sync(){
                const rows=Array.from(choiceList.querySelectorAll('.choice-row'));
                const values=rows.map(row=>row.querySelector('.choice-text').value.trim());
                optionsField.value=values.join('\n');
                const selected=rows.filter(row=>row.querySelector('.choice-correct').checked).map(row=>row.querySelector('.choice-text').value.trim()).filter(Boolean);
                expectedField.value=selected.join('\n');
                rows.forEach(row=>{row.querySelector('.choice-correct').disabled=!row.querySelector('.choice-text').value.trim()});
            }
            function draw(){
                choiceList.replaceChildren();
                const number=Math.max(2,parseInt(count.value,10)||2);
                count.value=number;
                while(options.length<number)options.push('');
                options.length=number;
                for(let i=0;i<number;i++){
                    const row=make('div','col-md-6 choice-row');
                    const group=make('div','input-group');
                    const selector=document.createElement('input');selector.type=type==='choix_unique'?'radio':'checkbox';selector.className='form-check-input choice-correct';selector.setAttribute('aria-label',answerLabel+' pour le choix '+(i+1));selector.name=type==='choix_unique'?radioName:'';
                    selector.checked=expected.includes(options[i])&&options[i]!=='';
                    const selectorWrap=make('span','input-group-text');selectorWrap.appendChild(selector);
                    const text=document.createElement('input');text.type='text';text.className='form-control choice-text';text.placeholder='Choix '+(i+1);text.value=options[i]||'';
                    text.addEventListener('input',sync);selector.addEventListener('change',sync);
                    group.append(selectorWrap,text);row.appendChild(group);choiceList.appendChild(row);
                }
                sync();
            }
            count.addEventListener('change',()=>{const rows=Array.from(choiceList.querySelectorAll('.choice-row'));options.splice(0,options.length,...rows.map(row=>row.querySelector('.choice-text').value));selectedValues=rows.filter(row=>row.querySelector('.choice-correct').checked).map(row=>row.querySelector('.choice-text').value.trim()).filter(Boolean);expected.splice(0,expected.length,...selectedValues);draw()});
            editor.appendChild(choiceList);draw();
        }else if(type==='vrai_faux'){
            if(!['true','false'].includes(expected[0])){expectedField.value='';expected.splice(0)}
            const label=make('label','form-label','Bonne réponse');
            const select=document.createElement('select');select.className='form-select';select.style.maxWidth='20rem';
            [['','Sélectionner la bonne réponse'],['true','Vrai'],['false','Faux']].forEach(([value,text])=>{const option=make('option','',text);option.value=value;option.selected=expected[0]===value;select.appendChild(option)});
            select.addEventListener('change',()=>{expectedField.value=select.value});
            editor.append(label,select);
        }else if(type==='reponse_courte'){
            const label=make('label','form-label','Réponse correcte attendue');
            const input=document.createElement('input');input.type='text';input.className='form-control';input.value=expectedField.value;input.addEventListener('input',()=>{expectedField.value=input.value});
            editor.append(label,input);
        }else if(type==='association'||type==='classement'){
            const label=make('label','form-label',type==='association'?'Associations attendues (une par ligne)':'Éléments dans l’ordre attendu (un par ligne)');
            const textarea=document.createElement('textarea');textarea.className='form-control';textarea.rows=4;textarea.value=expectedField.value;
            textarea.addEventListener('input',()=>{expectedField.value=textarea.value});
            editor.append(label,textarea);
        }else{
            const message=type==='depot_fichier'?'La réponse est un fichier remis par l’étudiant.':'La réponse sera évaluée manuellement après la remise.';
            editor.appendChild(make('p','form-text mb-0',message));
        }
    }
    box.querySelectorAll('.question-card').forEach(bind);
    document.getElementById('add-question').addEventListener('click',()=>{const card=template.content.firstElementChild.cloneNode(true);card.querySelectorAll('[data-field]').forEach(el=>{el.name=`questions[${index}][${el.dataset.field}]`;el.removeAttribute('data-field')});box.appendChild(card);bind(card);index++});
    document.getElementById('exam-form').addEventListener('submit',()=>box.querySelectorAll('.question-card').forEach((card,i)=>card.querySelectorAll('[name^="questions["]').forEach(el=>el.name=el.name.replace(/^questions\[\d+\]/,`questions[${i}]`))));
    })();
    </script>
    <?php
}

function page_exam_show(PDO $db, array $user, int $examId): void
{
    $user = require_role($user, ['admin','formateur']);
    $exam = authorize_exam($db, $user, $examId);
    $filiere = one($db, 'SELECT nom FROM filieres WHERE id=?', [$exam['filiere_id']]);
    $questions = all($db, 'SELECT * FROM questions WHERE examen_id=? ORDER BY ordre,id', [$examId]);
    $counts = all($db, 'SELECT statut,COUNT(*) AS n FROM compositions WHERE examen_id=? GROUP BY statut', [$examId]);
    page_heading($exam['titre'], $filiere['nom'] . ' · ' . $exam['ouvre_a'] . ' — ' . $exam['ferme_a']);
    ?>
    <p><?= status_badge($exam['statut']) ?> <span class="ms-2">Barème : <?= h($exam['note_maximale']) ?> · durée <?= (int)$exam['duree_minutes']?> min · <?= h($exam['cible'])?></span></p>
    <div class="d-flex gap-2 mb-3">
        <?php if($exam['statut']==='brouillon'):?><a class="btn btn-outline-primary" href="<?= h(url('exam_form',['id'=>$examId]))?>">Modifier le brouillon</a><?php endif;?>
        <?php if($exam['statut']!=='termine'):?><?php post_form('exam_publish',url('exam_show',['id'=>$examId]),'d-inline');?><input type="hidden" name="examen_id" value="<?= $examId?>"><button class="btn btn-success">Publier</button></form><?php endif;?>
        <a class="btn btn-outline-secondary" href="<?= h(url('exam_copies',['id'=>$examId]))?>">Copies</a>
    </div>
    <div class="card"><div class="card-body"><h2 class="h5">Questions (<?= count($questions)?>)</h2><?php foreach($questions as $i=>$q):?><article class="border-bottom py-3"><strong><?= $i+1?>. <?= h($q['enonce'])?></strong><span class="badge text-bg-secondary ms-2"><?= h($q['type'])?></span><span class="float-end"><?= h($q['points'])?> pt</span><?php if($q['consigne']):?><p class="text-muted mb-0"><?= h($q['consigne'])?></p><?php endif;?></article><?php endforeach;?></div></div>
    <div class="mt-3 text-muted">Copies : <?php foreach($counts as $c):?><?= h($c['statut'])?> <?= (int)$c['n']?> · <?php endforeach;?></div>
    <?php
}

function page_my_exams(PDO $db, array $user): void
{
    $student = student_for_user($db, $user);
    $filiereId = current_filiere_id($db, $student['filiere']) ?? 0;
    $exams = all($db, 'SELECT e.*,m.nom AS matiere_nom FROM examens e LEFT JOIN matieres m ON m.id=e.matiere_id WHERE e.statut IN ("publie","termine") AND e.filiere_id=? ORDER BY e.ouvre_a', [$filiereId]);
    $exams = array_values(array_filter($exams, fn ($exam) => exam_is_targeted($db, $exam, $student)));
    page_heading('Mes examens', 'Épreuves disponibles, compositions en cours et résultats publiés.');
    ?>
    <div class="card"><div class="card-body table-responsive"><table class="table table-striped"><thead><tr><th>Épreuve</th><th>Ouverture</th><th>Fermeture</th><th>Durée</th><th>État / note</th><th></th></tr></thead><tbody>
    <?php foreach($exams as $exam):
        $composition=one($db,'SELECT * FROM compositions WHERE examen_id=? AND inscrit_id=? ORDER BY id DESC LIMIT 1',[$exam['id'],$student['id']]);
        $now=new DateTimeImmutable();
        $open=$now>=new DateTimeImmutable($exam['ouvre_a']) && $now<new DateTimeImmutable($exam['ferme_a']);
        ?><tr><td><?= h($exam['titre'])?><br><small><?= h($exam['matiere_nom']??'')?></small></td><td><?= h($exam['ouvre_a'])?></td><td><?= h($exam['ferme_a'])?></td><td><?= (int)$exam['duree_minutes']?> min</td>
        <td><?= $composition?status_badge($composition['statut']):'—'?><?php if($composition&&$composition['publiee_a']):?><br><?= h($composition['note_finale'])?> / <?= h($exam['note_maximale'])?><?php endif;?></td>
        <td><?php if($composition&&$composition['statut']==='en_cours'):?><a class="btn btn-sm btn-primary" href="<?= h(url('composition',['id'=>$composition['id']]))?>">Reprendre</a><?php elseif($composition&&!empty($composition['publiee_a'])):?><a class="btn btn-sm btn-outline-primary" href="<?= h(url('result',['id'=>$composition['id']]))?>">Résultat</a><?php elseif($open&&$exam['statut']==='publie'):?><a class="btn btn-sm btn-primary" href="<?= h(url('instructions',['id'=>$exam['id']]))?>">Consignes</a><?php elseif($exam['statut']==='publie'):?><span class="text-muted small">Non ouverte</span><?php endif;?></td></tr>
    <?php endforeach;?>
    <?php if(!$exams):?><tr><td colspan="6" class="text-muted text-center">Aucun examen attribué.</td></tr><?php endif;?>
    </tbody></table></div></div>
    <?php
}

function page_instructions(PDO $db, array $user, int $examId, string $returnTo): void
{
    $user = require_role($user, ['etudiant']);
    $student = student_for_user($db, $user);
    $exam = one($db, 'SELECT * FROM examens WHERE id=? AND statut="publie"', [$examId]);
    if (!$exam || !exam_is_targeted($db, $exam, $student)) {
        throw new HttpException('Épreuve introuvable.',404);
    }
    page_heading('Consignes de l’épreuve', $exam['titre']);
    ?>
    <div class="card"><div class="card-body"><p><?= nl2br(h($exam['instructions']))?></p><ul><li>Durée : <?= (int)$exam['duree_minutes']?> minutes.</li><li>Fermeture : <?= h($exam['ferme_a'])?>.</li><li>Tentatives maximales : <?= (int)$exam['tentatives_max']?>.</li><li>Une sauvegarde automatique enregistre les réponses.</li></ul>
        <?php post_form('composition_start',$returnTo);?><input type="hidden" name="examen_id" value="<?= $examId?>"><div class="form-check mb-3"><input class="form-check-input" id="accept-rules" type="checkbox" required><label class="form-check-label" for="accept-rules">J’ai lu et j’accepte les consignes.</label></div><button class="btn btn-danger">Commencer l’épreuve</button></form>
    </div></div>
    <?php
}

function page_composition(PDO $db, array $user, int $compositionId, string $returnTo): void
{
    $user = require_role($user, ['etudiant']);
    $student = student_for_user($db, $user);
    $composition = one($db,'SELECT * FROM compositions WHERE id=? AND inscrit_id=?',[$compositionId,$student['id']]);
    if (!$composition || $composition['statut'] !== 'en_cours') {
        throw new HttpException('Composition indisponible.',409);
    }
    $exam = one($db,'SELECT * FROM examens WHERE id=?',[$composition['examen_id']]);
    if (new DateTimeImmutable() >= composition_deadline($composition,$exam)) {
        submit_composition($db,$compositionId);
        flash('status','Temps écoulé : la copie a été soumise automatiquement.');
        redirect(url('my_exams'));
    }
    $questions=all($db,'SELECT * FROM questions WHERE examen_id=? ORDER BY ordre,id',[$exam['id']]);
    if (!empty($composition['question_order'])) {
        $ids=json_decode($composition['question_order'],true)?:[];
        $byId=[];foreach($questions as $q){$byId[$q['id']]=$q;}
        $questions=array_values(array_filter(array_map(static fn($id)=>$byId[$id]??null,$ids)));
    } elseif ($exam['melanger_questions']) {
        shuffle($questions);
        $ids=array_column($questions,'id');
        execute($db,'UPDATE compositions SET question_order=? WHERE id=?',[json_encode($ids),$compositionId]);
    }
    $responses=all($db,'SELECT * FROM reponses WHERE composition_id=?',[$compositionId]);
    $byQuestion=[];foreach($responses as $response){$byQuestion[(int)$response['question_id']]=$response;}
    $deadline=composition_deadline($composition,$exam)->getTimestamp();
    page_heading($exam['titre'], 'Les réponses sont sauvegardées automatiquement. N’attends pas la dernière seconde pour soumettre.');
    ?>
    <div class="alert alert-warning d-flex justify-content-between"><span>Temps restant</span><strong class="timer" id="exam-timer" data-deadline="<?= $deadline?>">--:--</strong></div>
    <div id="save-status" class="small text-muted mb-2" aria-live="polite">Sauvegarde automatique activée.</div>
    <?php foreach($questions as $index=>$q):
        $answer=$byQuestion[(int)$q['id']]['contenu']??null;$decoded=$answer!==null?json_decode($answer,true):null;
        $options=json_decode((string)$q['options'],true)?:[];
        if($exam['melanger_choix']){shuffle($options);}
        ?>
        <section class="card mb-3 question-card"><div class="card-body"><h2 class="h5">Question <?= $index+1?> <small class="text-muted">(<?= h($q['points'])?> pt)</small></h2><p><?= nl2br(h($q['enonce']))?></p><?php if($q['consigne']):?><div class="alert alert-light"><?= h($q['consigne'])?></div><?php endif;?>
            <?php if($q['fichier']):?><p><a href="<?= h(url('question_file',['id'=>$q['id']]))?>">Télécharger le document joint</a></p><?php endif;?>
            <form class="answer-form" method="post" enctype="multipart/form-data">
                <?= csrf_field()?><input type="hidden" name="action" value="save_answer"><input type="hidden" name="composition_id" value="<?= $compositionId?>"><input type="hidden" name="question_id" value="<?= (int)$q['id']?>"><input type="hidden" name="return_to" value="<?= h($returnTo)?>">
                <?php if(in_array($q['type'],['choix_unique','vrai_faux'],true)):?>
                    <?php foreach($q['type']==='vrai_faux'?['true'=>'Vrai','false'=>'Faux']:$options as $key=>$option):$value=$q['type']==='vrai_faux'?$key:$option;?><div class="form-check"><input class="form-check-input answer-input" type="radio" name="reponse" value="<?= h($value)?>" <?= (string)$decoded===(string)$value?'checked':''?>><label class="form-check-label"><?= h($option)?></label></div><?php endforeach;?>
                <?php elseif($q['type']==='choix_multiple'||$q['type']==='association'||$q['type']==='classement'):?>
                    <?php if(in_array($q['type'],['classement','association'],true)):?><p class="small text-muted"><?= $q['type']==='classement'?'Saisis les éléments dans l’ordre attendu.':'Saisis une association par ligne.'?></p><textarea class="form-control answer-input" name="reponse" rows="4"><?= h(is_array($decoded)?implode("\n",$decoded):(string)$decoded)?></textarea><?php else:foreach($options as $option):?><div class="form-check"><input class="form-check-input answer-input" type="checkbox" name="reponse[]" value="<?= h($option)?>" <?= is_array($decoded)&&in_array($option,$decoded,true)?'checked':''?>><label class="form-check-label"><?= h($option)?></label></div><?php endforeach;endif;?>
                <?php elseif($q['type']==='depot_fichier'):?>
                    <input class="form-control answer-input" type="file" name="fichier" accept=".pdf,.doc,.docx,.zip,.png,.jpg,.jpeg,.txt">
                    <?php if(!empty($byQuestion[(int)$q['id']]['fichier'])):?><p><a href="<?= h(url('response_file',['id'=>$byQuestion[(int)$q['id']]['id']]))?>">Fichier déjà remis</a></p><?php endif;?>
                <?php else:?>
                    <textarea class="form-control answer-input" name="reponse" rows="<?= in_array($q['type'],['developpement','pratique'],true)?8:3?>"><?= h(is_array($decoded)?implode("\n",$decoded):(string)$decoded)?></textarea>
                    <?php if($q['type']==='pratique'):?><label class="form-label mt-2">Joindre un fichier (facultatif)</label><input class="form-control answer-input" type="file" name="fichier" accept=".pdf,.doc,.docx,.zip,.png,.jpg,.jpeg,.txt"><?php endif;?>
                <?php endif;?>
                <small class="save-hint text-muted"></small>
            </form>
        </div></section>
    <?php endforeach;?>
    <div id="question-navigation" class="d-flex align-items-center gap-2 mb-3 <?= $exam['retour_questions'] ? 'd-none' : '' ?>">
        <button type="button" class="btn btn-outline-secondary" id="next-question">Question suivante</button>
        <span id="question-position" class="text-muted"></span>
    </div>
    <?php post_form('composition_submit',$returnTo);?><input type="hidden" name="composition_id" value="<?= $compositionId?>"><button class="btn btn-danger btn-lg" onclick="return confirm('Soumettre définitivement la copie ?')">Soumettre ma copie</button></form>
    <script>
    (() => {
        const status = document.getElementById('save-status');
        const forms = [...document.querySelectorAll('.answer-form')];
        function send(form) {
            const hint = form.querySelector('.save-hint');
            return fetch(location.pathname + '?page=composition', {
                method: 'POST',
                body: new FormData(form),
                headers: {'Accept': 'application/json'}
            }).then(response => {
                if (!response.ok) throw new Error('Save failed');
                return response.json();
            }).then(result => {
                hint.textContent = 'Sauvegardé à ' + new Date(result.saved_at).toLocaleTimeString();
                hint.className = 'save-hint small text-success';
            }).catch(() => {
                hint.textContent = 'Échec de la sauvegarde';
                hint.className = 'save-hint small text-danger';
                status.textContent = 'Une réponse n’a pas pu être sauvegardée.';
                throw new Error('Save failed');
            });
        }
        forms.forEach(form => form.querySelectorAll('.answer-input').forEach(input => {
            input.addEventListener('change', () => send(form).catch(() => {}));
        }));
        const cards = [...document.querySelectorAll('.question-card')];
        const allowReturn = <?= (int) $exam['retour_questions'] ?> === 1;
        const navigation = document.getElementById('question-navigation');
        const submitForm = navigation.nextElementSibling;
        if (!allowReturn && cards.length) {
            let current = 0;
            const next = document.getElementById('next-question');
            const position = document.getElementById('question-position');
            function showQuestion() {
                cards.forEach((card, index) => card.classList.toggle('d-none', index !== current));
                position.textContent = 'Question ' + (current + 1) + ' sur ' + cards.length;
                next.textContent = current === cards.length - 1 ? 'Terminer les questions' : 'Question suivante';
            }
            showQuestion();
            next.addEventListener('click', async () => {
                try {
                    if (forms[current]) await send(forms[current]);
                } catch {
                    return;
                }
                if (current < cards.length - 1) {
                    current++;
                    showQuestion();
                } else {
                    navigation.classList.add('d-none');
                    submitForm.classList.remove('d-none');
                }
            });
            submitForm.classList.add('d-none');
        } else {
            navigation.classList.add('d-none');
        }
        submitForm.addEventListener('submit', async event => {
            event.preventDefault();
            try {
                await Promise.all(forms.map(send));
                submitForm.submit();
            } catch {
                status.textContent = 'La soumission est suspendue : une réponse n’a pas été sauvegardée.';
            }
        });
        const timer = document.getElementById('exam-timer');
        function tick() {
            const left = Math.max(0, Number(timer.dataset.deadline) - Math.floor(Date.now() / 1000));
            timer.textContent = Math.floor(left / 60) + ':' + String(left % 60).padStart(2, '0');
            if (left === 0) location.reload();
        }
        tick();
        setInterval(tick, 1000);
    })();
    </script>
    <?php
}

function page_result(PDO $db, array $user, int $compositionId): void
{
    $user=require_role($user,['etudiant']);
    $student=student_for_user($db,$user);
    $composition=one($db,'SELECT c.*,e.titre,e.note_maximale,e.afficher_note,e.afficher_correction,e.note_reussite FROM compositions c JOIN examens e ON e.id=c.examen_id WHERE c.id=? AND c.inscrit_id=? AND c.publiee_a IS NOT NULL',[$compositionId,$student['id']]);
    if(!$composition){throw new HttpException('Résultat indisponible.',403);}
    page_heading('Résultat publié',$composition['titre']);
    ?>
    <div class="card mb-3"><div class="card-body"><div class="display-6"><?= h($composition['note_finale'])?> / <?= h($composition['note_maximale'])?></div><p class="mb-0">Publication : <?= h($composition['publiee_a'])?></p><?php if($composition['commentaire_correction']):?><p class="mt-3"><?= nl2br(h($composition['commentaire_correction']))?></p><?php endif;?></div></div>
    <p><a class="btn btn-outline-primary" href="<?= h(url('result_pdf',['id'=>$compositionId]))?>">Télécharger le relevé PDF</a></p>
    <?php if($composition['afficher_correction']):$answers=all($db,'SELECT q.*,r.contenu,r.note,r.commentaire FROM questions q LEFT JOIN reponses r ON r.question_id=q.id AND r.composition_id=? WHERE q.examen_id=? ORDER BY q.ordre,q.id',[$compositionId,$composition['examen_id']]);?>
        <div class="card"><div class="card-body"><h2 class="h5">Correction</h2><?php foreach($answers as $i=>$answer):$expected=json_decode((string)$answer['reponse_attendue'],true);?><article class="border-bottom py-3"><h3 class="h6">Question <?= $i+1?> · <?= h($answer['points'])?> points</h3><p><?= nl2br(h($answer['enonce']))?></p><p><strong>Ta réponse :</strong> <?= h(is_array(json_decode((string)$answer['contenu'],true))?implode(', ',json_decode((string)$answer['contenu'],true)):json_decode((string)$answer['contenu'],true))?></p><p><strong>Réponse attendue :</strong> <?= h(is_array($expected)?implode(', ',$expected):$expected)?></p><?php if($answer['commentaire']):?><p><?= h($answer['commentaire'])?></p><?php endif;?></article><?php endforeach;?></div></div>
    <?php endif;?>
    <?php
}

function page_corrections(PDO $db, array $user): void
{
    $user=require_role($user,['admin','formateur']);
    $where=$user['role']==='admin'?'':'WHERE e.formateur_id=?';
    $params=$user['role']==='admin'?[]:[$user['id']];
    $exams=all($db,'SELECT e.*, (SELECT COUNT(*) FROM compositions c WHERE c.examen_id=e.id AND c.statut="soumise") AS pending, (SELECT COUNT(*) FROM compositions c WHERE c.examen_id=e.id AND c.statut="corrigee") AS corrected FROM examens e '.$where.' ORDER BY e.created_at DESC',$params);
    page_heading('Corrections et résultats','Corrige les copies et publie les notes une fois toutes les compositions traitées.');
    ?>
    <div class="card"><div class="card-body table-responsive"><table class="table"><thead><tr><th>Épreuve</th><th>À corriger</th><th>Corrigées</th><th>État</th><th></th></tr></thead><tbody><?php foreach($exams as $exam):?><tr><td><?= h($exam['titre'])?></td><td><?= (int)$exam['pending']?></td><td><?= (int)$exam['corrected']?></td><td><?= status_badge($exam['statut'])?></td><td><a class="btn btn-sm btn-outline-primary" href="<?= h(url('exam_copies',['id'=>$exam['id']]))?>">Copies</a></td></tr><?php endforeach;?></tbody></table></div></div>
    <?php
}

function page_exam_copies(PDO $db, array $user, int $examId, string $returnTo): void
{
    $user=require_role($user,['admin','formateur']);
    $exam=authorize_exam($db,$user,$examId);
    $copies=all($db,'SELECT c.*,i.nom,i.prenom,i.matricule FROM compositions c JOIN inscrits i ON i.id=c.inscrit_id WHERE c.examen_id=? AND c.statut IN ("soumise","corrigee") ORDER BY c.soumise_a DESC,c.id DESC',[$examId]);
    page_heading('Copies à corriger',$exam['titre']);
    ?>
    <div class="d-flex gap-2 mb-3"><a class="btn btn-outline-secondary" href="<?= h(url('export_csv',['id'=>$examId]))?>">Exporter CSV</a><a class="btn btn-outline-secondary" href="<?= h(url('export_pdf',['id'=>$examId]))?>">Exporter PDF</a>
        <?php post_form('results_publish',$returnTo,'d-inline');?><input type="hidden" name="examen_id" value="<?= $examId?>"><button class="btn btn-success">Publier les résultats</button></form></div>
    <div class="card"><div class="card-body table-responsive"><table class="table"><thead><tr><th>Étudiant</th><th>Soumission</th><th>Statut</th><th>Note auto</th><th>Note finale</th><th></th></tr></thead><tbody><?php foreach($copies as $copy):?><tr><td><?= h($copy['prenom'].' '.$copy['nom'])?><br><small><?= h($copy['matricule'])?></small></td><td><?= h($copy['soumise_a'])?></td><td><?= status_badge($copy['statut'])?></td><td><?= h($copy['note_automatique'])?></td><td><?= h($copy['note_finale'])?></td><td><a class="btn btn-sm btn-outline-primary" href="<?= h(url('grade_copy',['id'=>$copy['id']]))?>"><?= $copy['statut']==='corrigee'?'Voir / modifier':'Corriger'?></a></td></tr><?php endforeach;?></tbody></table></div></div>
    <?php
}

function page_grade_copy(PDO $db, array $user, int $compositionId, string $returnTo): void
{
    $user=require_role($user,['admin','formateur']);
    $composition=one($db,'SELECT c.*,i.nom,i.prenom,i.matricule,e.titre,e.note_maximale,e.id AS exam_id FROM compositions c JOIN inscrits i ON i.id=c.inscrit_id JOIN examens e ON e.id=c.examen_id WHERE c.id=?',[$compositionId]);
    if(!$composition){throw new HttpException('Copie introuvable.',404);}
    $exam=authorize_exam($db,$user,(int)$composition['exam_id']);
    $questions=all($db,'SELECT q.*,r.contenu,r.fichier AS reponse_fichier,r.note AS note_attribuee,r.commentaire AS commentaire_reponse FROM questions q LEFT JOIN reponses r ON r.question_id=q.id AND r.composition_id=? WHERE q.examen_id=? ORDER BY q.ordre,q.id',[$compositionId,$exam['id']]);
    page_heading('Correction de copie',$composition['titre'].' · '.$composition['prenom'].' '.$composition['nom'].' · '.$composition['matricule']);
    ?>
    <div class="alert alert-info">Note automatique : <?= h($composition['note_automatique'])?> · Note finale actuelle : <?= h($composition['note_finale'])?> / <?= h($composition['note_maximale'])?></div>
    <?php post_form('grade',$returnTo);?><input type="hidden" name="composition_id" value="<?= $compositionId?>">
        <?php foreach($questions as $i=>$q):$auto=in_array($q['type'],['choix_unique','choix_multiple','vrai_faux','reponse_courte','association','classement'],true);$answer=json_decode((string)$q['contenu'],true);?><section class="card mb-3"><div class="card-body"><h2 class="h6">Question <?= $i+1?> · <?= h($q['points'])?> pt · <?= h($q['type'])?></h2><p><?= nl2br(h($q['enonce']))?></p><div class="alert alert-light"><strong>Réponse :</strong> <?= h(is_array($answer)?implode(', ',$answer):$answer)?></div><?php if($q['reponse_fichier']):?><a href="<?= h(url('response_file',['id'=>one($db,'SELECT id FROM reponses WHERE composition_id=? AND question_id=?',[$compositionId,$q['id']])['id']]))?>">Télécharger la remise</a><?php endif;?><?php if(!$auto):?><div class="row g-2 mt-2"><div class="col-md-3"><label class="form-label">Note</label><input class="form-control" type="number" min="0" max="<?= h($q['points'])?>" step=".01" name="notes[<?= (int)$q['id']?>]" value="<?= h($q['note_attribuee']??'')?>" required></div><div class="col-md-9"><label class="form-label">Commentaire</label><input class="form-control" name="commentaires[<?= (int)$q['id']?>]" value="<?= h($q['commentaire_reponse'])?>"></div></div><?php else:?><p class="text-muted mb-0">Correction automatique : <?= h($q['note_attribuee']??0)?> / <?= h($q['points'])?></p><?php endif;?></div></section><?php endforeach;?>
        <div class="mb-3"><label class="form-label">Commentaire général</label><textarea class="form-control" name="commentaire_general" rows="3"><?= h($composition['commentaire_correction'])?></textarea></div><button class="btn btn-primary">Enregistrer la correction</button>
    </form>
    <?php
}

function page_statistics(PDO $db, array $user): void
{
    require_role($user,['admin']);
    $rows=all($db,'SELECT i.filiere AS nom,COUNT(*) AS copies,AVG(c.note_finale) AS moyenne,SUM(CASE WHEN c.note_finale>=COALESCE(e.note_reussite,0) THEN 1 ELSE 0 END) AS admis FROM compositions c JOIN examens e ON e.id=c.examen_id JOIN inscrits i ON i.id=c.inscrit_id WHERE c.publiee_a IS NOT NULL GROUP BY i.filiere ORDER BY i.filiere');
    page_heading('Statistiques des résultats','Résultats publiés regroupés par filière.');
    ?>
    <div class="card"><div class="card-body table-responsive"><table class="table"><thead><tr><th>Filière</th><th>Copies</th><th>Moyenne</th><th>Admis</th><th>Taux de réussite</th></tr></thead><tbody><?php foreach($rows as $row):$rate=(int)$row['copies']?round((int)$row['admis']*100/(int)$row['copies'],1):0;?><tr><td><?= h($row['nom'])?></td><td><?= (int)$row['copies']?></td><td><?= h(number_format((float)$row['moyenne'],2,',',' '))?></td><td><?= (int)$row['admis']?></td><td><?= h($rate)?> %</td></tr><?php endforeach;?></tbody></table></div></div>
    <?php
}

switch ($page) {
    case 'login':
        if ($user) {
            redirect(url('dashboard'));
        }
        page_login($db);
        break;
    case 'register':
        if ($user) {
            redirect(url('dashboard'));
        }
        page_login($db);
        break;
    case 'dashboard':
        page_dashboard($db, require_user($user));
        break;
    case 'profile':
        page_profile(require_user($user), $returnTo);
        break;
    case 'students':
        page_students($db, require_user($user), $returnTo);
        break;
    case 'student_edit':
        $user=require_role($user,['admin']);
        $editing=one($db,'SELECT * FROM inscrits WHERE id=?',[(int)($_GET['id']??0)]);
        if(!$editing){throw new HttpException('Étudiant introuvable.',404);}
        page_students($db,$user,$returnTo,$editing);
        break;
    case 'academic':
        page_academic($db,require_user($user),$returnTo);
        break;
    case 'payments':
        page_payments($db,require_user($user),$returnTo);
        break;
    case 'bilan':
        page_bilan($db,require_user($user));
        break;
    case 'attendance':
        page_attendance($db,require_user($user),$returnTo);
        break;
    case 'exams':
        page_exams($db,require_role($user,['admin','formateur']));
        break;
    case 'exam_form':
        $user=require_role($user,['admin','formateur']);
        $exam=null;
        if(isset($_GET['id'])){
            $exam=authorize_exam($db,$user,(int)$_GET['id']);
            if($exam['statut']!=='brouillon'||one($db,'SELECT id FROM compositions WHERE examen_id=? LIMIT 1',[$exam['id']])){throw new HttpException('Seuls les brouillons sans composition peuvent être modifiés.',409);}
        }
        page_exam_form($db,$user,$returnTo,$exam);
        break;
    case 'exam_show':
        page_exam_show($db,require_user($user),(int)($_GET['id']??0));
        break;
    case 'my_exams':
        page_my_exams($db,require_user($user));
        break;
    case 'instructions':
        page_instructions($db,require_user($user),(int)($_GET['id']??0),$returnTo);
        break;
    case 'composition':
        page_composition($db,require_user($user),(int)($_GET['id']??0),$returnTo);
        break;
    case 'result':
        page_result($db,require_user($user),(int)($_GET['id']??0));
        break;
    case 'corrections':
        page_corrections($db,require_user($user));
        break;
    case 'exam_copies':
        page_exam_copies($db,require_user($user),(int)($_GET['id']??0),$returnTo);
        break;
    case 'grade_copy':
        page_grade_copy($db,require_user($user),(int)($_GET['id']??0),$returnTo);
        break;
    case 'statistics':
        page_statistics($db,require_user($user));
        break;
    default:
        throw new HttpException('Page introuvable.',404);
}
