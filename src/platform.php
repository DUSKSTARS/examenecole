<?php
declare(strict_types=1);

function transaction(PDO $db, callable $work): mixed
{
    $db->beginTransaction();
    try {
        $result = $work();
        $db->commit();
        return $result;
    } catch (Throwable $exception) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $exception;
    }
}

function require_method(string $method): void
{
    if ($_SERVER['REQUEST_METHOD'] !== $method) {
        throw new HttpException('Méthode non autorisée.', 405);
    }
}

function next_matricule(PDO $db): string
{
    do {
        $value = 'CFRII-' . date('Y') . '-' . str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT);
    } while (one($db, 'SELECT id FROM inscrits WHERE matricule = ?', [$value]));
    return $value;
}

function email_value(string $key = 'email'): string
{
    $value = trim((string) ($_POST[$key] ?? ''));
    if (!filter_var($value, FILTER_VALIDATE_EMAIL) || mb_strlen($value) > 255) {
        throw new HttpException('Adresse courriel invalide.');
    }
    return mb_strtolower($value);
}

function valid_date(string $value, bool $future = false): string
{
    $date = DateTimeImmutable::createFromFormat('Y-m-d', $value);
    if (!$date || $date->format('Y-m-d') !== $value || ($future && $date >= new DateTimeImmutable('today'))) {
        throw new HttpException('Date invalide.');
    }
    return $value;
}

function current_filiere_id(PDO $db, string $filiereName): ?int
{
    $row = one($db, 'SELECT id FROM filieres WHERE nom = ?', [$filiereName]);
    return $row ? (int) $row['id'] : null;
}

function role_user(PDO $db, int $userId, array $roles): array
{
    $user = one($db, 'SELECT * FROM users WHERE id = ?', [$userId]);
    if (!$user || !in_array($user['role'], $roles, true)) {
        throw new HttpException('Accès non autorisé.', 403);
    }
    return $user;
}

function authorize_exam(PDO $db, array $user, int $examId): array
{
    $exam = one($db, 'SELECT * FROM examens WHERE id = ?', [$examId]);
    if (!$exam) {
        throw new HttpException('Épreuve introuvable.', 404);
    }
    if ($user['role'] !== 'admin' && (int) $exam['formateur_id'] !== (int) $user['id']) {
        throw new HttpException('Tu ne peux pas gérer cette épreuve.', 403);
    }
    return $exam;
}

function student_for_user(PDO $db, array $user): array
{
    if ($user['role'] !== 'etudiant' || empty($user['inscrit_id'])) {
        throw new HttpException('Compte étudiant inactif.', 403);
    }
    $student = one($db, 'SELECT * FROM inscrits WHERE id = ? AND statut = "actif"', [(int) $user['inscrit_id']]);
    if (!$student) {
        throw new HttpException('Compte étudiant inactif.', 403);
    }
    return $student;
}

function exam_is_targeted(PDO $db, array $exam, array $student): bool
{
    if ($exam['cible'] === 'individus') {
        return (bool) one($db, 'SELECT 1 FROM examen_inscrit WHERE examen_id = ? AND inscrit_id = ?', [$exam['id'], $student['id']]);
    }
    $filiereId = current_filiere_id($db, $student['filiere']);
    return $filiereId === (int) $exam['filiere_id']
        && (empty($exam['promotion_id']) || (int) $exam['promotion_id'] === (int) $student['promotion_id'])
        && ($exam['cible'] !== 'classe' || $exam['classe'] === $student['classe']);
}

function attendance_candidates(PDO $db, int $promotionId, ?array $exam): array
{
    $select = 'SELECT i.id,i.nom,i.prenom,i.matricule,i.filiere,i.promotion_id,i.classe
               FROM inscrits i WHERE i.statut="actif" AND i.promotion_id=?';

    if ($exam === null) {
        return all($db, $select . ' ORDER BY i.nom,i.prenom', [$promotionId]);
    }

    if ($exam['cible'] === 'individus') {
        return all(
            $db,
            'SELECT i.id,i.nom,i.prenom,i.matricule,i.filiere,i.promotion_id,i.classe
             FROM inscrits i JOIN examen_inscrit ei ON ei.inscrit_id=i.id
             WHERE i.statut="actif" AND i.promotion_id=? AND ei.examen_id=?
             ORDER BY i.nom,i.prenom',
            [$promotionId, $exam['id']]
        );
    }

    $filiere = one($db, 'SELECT nom FROM filieres WHERE id=?', [$exam['filiere_id']]);
    if (!$filiere) {
        return [];
    }

    $students = all($db, $select . ' ORDER BY i.nom,i.prenom', [$promotionId]);
    return array_values(array_filter(
        $students,
        static fn (array $student): bool => $student['filiere'] === $filiere['nom']
            && (empty($exam['promotion_id']) || (int) $exam['promotion_id'] === (int) $student['promotion_id'])
            && ($exam['cible'] !== 'classe' || $exam['classe'] === $student['classe'])
    ));
}

function composition_deadline(array $composition, array $exam): DateTimeImmutable
{
    $started = new DateTimeImmutable($composition['commencee_a']);
    return $started->modify('+' . (int) $exam['duree_minutes'] . ' minutes');
}

function answer_matches(string $type, mixed $actual, mixed $expected): bool
{
    if ($type === 'reponse_courte') {
        $expectedValues = is_array($expected) ? $expected : [$expected];
        $actualValue = mb_strtolower(trim((string) $actual));
        if ($actualValue === '') {
            return false;
        }
        foreach ($expectedValues as $expectedValue) {
            if ($actualValue === mb_strtolower(trim((string) $expectedValue))) {
                return true;
            }
        }
        return false;
    }
    if (in_array($type, ['choix_multiple', 'association', 'classement'], true)) {
        if (!is_array($actual) || !is_array($expected)) {
            return false;
        }
        if ($type !== 'classement') {
            sort($actual);
            sort($expected);
        }
        return $actual === $expected;
    }
    return $actual !== null && (string) $actual === (string) $expected;
}

function submit_composition(PDO $db, int $compositionId): void
{
    transaction($db, function () use ($db, $compositionId): void {
        $composition = one($db, 'SELECT * FROM compositions WHERE id = ? FOR UPDATE', [$compositionId]);
        if (!$composition || $composition['statut'] !== 'en_cours') {
            return;
        }
        $exam = one($db, 'SELECT * FROM examens WHERE id = ?', [$composition['examen_id']]);
        if (!$exam) {
            throw new HttpException('Épreuve liée à la composition introuvable.', 404);
        }
        $questions = all($db, 'SELECT * FROM questions WHERE examen_id = ? ORDER BY ordre, id', [$exam['id']]);
        $responses = all($db, 'SELECT * FROM reponses WHERE composition_id = ?', [$compositionId]);
        $responseByQuestion = [];
        foreach ($responses as $response) {
            $responseByQuestion[(int) $response['question_id']] = $response;
        }
        $autoScore = 0.0;
        $hasManual = false;
        foreach ($questions as $question) {
            $autoType = in_array($question['type'], [
                'choix_unique', 'choix_multiple', 'vrai_faux', 'reponse_courte', 'association', 'classement',
            ], true);
            if (!$autoType) {
                $hasManual = true;
                continue;
            }
            $response = $responseByQuestion[(int) $question['id']] ?? null;
            $actual = $response ? json_decode((string) $response['contenu'], true) : null;
            if (!is_array($actual) && $response && $response['contenu'] !== null) {
                $actual = (string) $response['contenu'];
            }
            $expected = json_decode((string) $question['reponse_attendue'], true);
            if (!is_array($expected) && $question['reponse_attendue'] !== null) {
                $expected = (string) $question['reponse_attendue'];
            }
            $score = answer_matches($question['type'], $actual, $expected) ? (float) $question['points'] : 0.0;
            $autoScore += $score;
            if ($response) {
                execute($db, 'UPDATE reponses SET note = ?, updated_at = NOW() WHERE id = ?', [$score, $response['id']]);
            }
        }
        $showNow = !$hasManual && (bool) $exam['afficher_note'];
        execute(
            $db,
            'UPDATE compositions SET statut = ?, soumise_a = NOW(), note_automatique = ?, note_finale = ?, corrigee_a = ?, publiee_a = ?, updated_at = NOW() WHERE id = ?',
            [
                $showNow ? 'corrigee' : 'soumise',
                $autoScore,
                $showNow ? $autoScore : null,
                $showNow ? date('Y-m-d H:i:s') : null,
                $showNow ? date('Y-m-d H:i:s') : null,
                $compositionId,
            ]
        );
    });
}

function submit_expired_compositions(PDO $db): void
{
    $rows = all(
        $db,
        'SELECT c.id, c.commencee_a, e.duree_minutes
         FROM compositions c JOIN examens e ON e.id = c.examen_id
         WHERE c.statut = "en_cours"'
    );
    $now = new DateTimeImmutable();
    foreach ($rows as $row) {
        if ($now >= composition_deadline($row, $row)) {
            submit_composition($db, (int) $row['id']);
        }
    }
}

function save_question_file(int $examId, int $questionIndex): ?string
{
    $file = $_FILES['questions']['tmp_name'][$questionIndex]['fichier'] ?? '';
    $error = $_FILES['questions']['error'][$questionIndex]['fichier'] ?? UPLOAD_ERR_NO_FILE;
    if ($error === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($error !== UPLOAD_ERR_OK || ($_FILES['questions']['size'][$questionIndex]['fichier'] ?? 0) > 10 * 1024 * 1024) {
        throw new HttpException('Le fichier de question dépasse la limite de 10 Mo ou n’a pas pu être téléversé.');
    }
    $name = (string) ($_FILES['questions']['name'][$questionIndex]['fichier'] ?? '');
    $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (!in_array($extension, ['pdf', 'doc', 'docx', 'png', 'jpg', 'jpeg', 'txt'], true)) {
        throw new HttpException('Format de document de question non autorisé.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file);
    $allowedMime = ['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'image/png', 'image/jpeg', 'text/plain'];
    if ($mime === false || !in_array($mime, $allowedMime, true)) {
        throw new HttpException('Le type du document de question n’est pas autorisé.');
    }
    $directory = dirname(__DIR__) . '/storage/private/exams/' . $examId . '/questions';
    if (!is_dir($directory) && !mkdir($directory, 0770, true) && !is_dir($directory)) {
        throw new RuntimeException('Impossible de créer le répertoire des questions.');
    }
    $stored = bin2hex(random_bytes(16)) . '.' . $extension;
    if (!move_uploaded_file($file, $directory . '/' . $stored)) {
        throw new RuntimeException('Impossible d’enregistrer le document de question.');
    }
    return 'exams/' . $examId . '/questions/' . $stored;
}

function save_answer_file(int $compositionId): ?string
{
    if (!isset($_FILES['fichier']) || $_FILES['fichier']['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    $file = $_FILES['fichier'];
    if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 10 * 1024 * 1024) {
        throw new HttpException('Le fichier de réponse dépasse la limite de 10 Mo ou n’a pas pu être téléversé.');
    }
    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($extension, ['pdf', 'doc', 'docx', 'zip', 'png', 'jpg', 'jpeg', 'txt'], true)) {
        throw new HttpException('Format de remise non autorisé.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $allowedMime = ['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/x-zip-compressed', 'image/png', 'image/jpeg', 'text/plain', 'application/octet-stream'];
    if ($mime === false || !in_array($mime, $allowedMime, true)) {
        throw new HttpException('Le type du fichier remis n’est pas autorisé.');
    }
    $directory = dirname(__DIR__) . '/storage/private/compositions/' . $compositionId;
    if (!is_dir($directory) && !mkdir($directory, 0770, true) && !is_dir($directory)) {
        throw new RuntimeException('Impossible de créer le répertoire de remise.');
    }
    $stored = bin2hex(random_bytes(16)) . '.' . $extension;
    if (!move_uploaded_file($file['tmp_name'], $directory . '/' . $stored)) {
        throw new RuntimeException('Impossible d’enregistrer la remise.');
    }
    return 'compositions/' . $compositionId . '/' . $stored;
}

function store_exam(PDO $db, array $user, ?int $examId = null): int
{
    $user = require_role($user, ['admin', 'formateur']);
    $title = required_string('titre');
    $filiereId = positive_int('filiere_id');
    $filiere = one($db, 'SELECT * FROM filieres WHERE id = ? AND active = 1', [$filiereId]);
    if (!$filiere) {
        throw new HttpException('Filière introuvable ou inactive.');
    }
    if ($user['role'] === 'formateur' && !one($db, 'SELECT 1 FROM filiere_user WHERE filiere_id = ? AND user_id = ?', [$filiereId, $user['id']])) {
        throw new HttpException('Tu n’es pas affecté à cette filière.', 403);
    }
    $opens = trim((string) ($_POST['ouvre_a'] ?? ''));
    $closes = trim((string) ($_POST['ferme_a'] ?? ''));
    $opensDate = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $opens);
    $closesDate = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $closes);
    if (!$opensDate || !$closesDate || $closesDate <= $opensDate) {
        throw new HttpException('Les dates d’ouverture et de fermeture sont invalides.');
    }
    $duration = positive_int('duree_minutes');
    $maxScore = (float) ($_POST['note_maximale'] ?? 0);
    $coefficient = (float) ($_POST['coefficient'] ?? 0);
    $passScore = ($_POST['note_reussite'] ?? '') === '' ? null : (float) $_POST['note_reussite'];
    $examType = (string) ($_POST['type'] ?? '');
    $attemptLimit = filter_var($_POST['tentatives_max'] ?? null, FILTER_VALIDATE_INT);
    if ($duration > 600 || $maxScore <= 0 || $coefficient <= 0 || $coefficient > 100
        || ($passScore !== null && ($passScore < 0 || $passScore > $maxScore))
        || !in_array($examType, ['theorique', 'pratique', 'mixte'], true)
        || $attemptLimit === false || $attemptLimit < 1 || $attemptLimit > 10) {
        throw new HttpException('Durée, barème ou coefficient invalide.');
    }
    $target = (string) ($_POST['cible'] ?? '');
    if (!in_array($target, ['promotion', 'classe', 'individus'], true)) {
        throw new HttpException('Type de ciblage invalide.');
    }
    $class = trim((string) ($_POST['classe'] ?? ''));
    $studentIds = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['etudiants'] ?? [])))));
    if (($target === 'classe' && $class === '') || ($target === 'individus' && !$studentIds)) {
        throw new HttpException('Renseigne la classe ou sélectionne au moins un étudiant.');
    }
    $promotionId = ($_POST['promotion_id'] ?? '') === '' ? null : positive_int('promotion_id');
    if ($promotionId && !one($db, 'SELECT id FROM promotions WHERE id=?', [$promotionId])) {
        throw new HttpException('Promotion invalide.');
    }
    $subjectId = ($_POST['matiere_id'] ?? '') === '' ? null : positive_int('matiere_id');
    if ($promotionId && !one($db, 'SELECT id FROM promotions WHERE id = ? AND active = 1', [$promotionId])) {
        throw new HttpException('Promotion invalide.');
    }
    if ($subjectId) {
        $subject = one($db, 'SELECT * FROM matieres WHERE id = ? AND filiere_id = ?', [$subjectId, $filiereId]);
        if (!$subject) {
            throw new HttpException('La matière ne correspond pas à la filière choisie.');
        }
        if ($user['role'] === 'formateur' && !one($db, 'SELECT 1 FROM matiere_user WHERE matiere_id = ? AND user_id = ?', [$subjectId, $user['id']])) {
            throw new HttpException('Tu n’es pas affecté à cette matière.', 403);
        }
    }
    $questions = (array) ($_POST['questions'] ?? []);
    if (!$questions) {
        throw new HttpException('Ajoute au moins une question.');
    }
    $questionTypes = ['choix_unique', 'choix_multiple', 'vrai_faux', 'reponse_courte', 'developpement', 'pratique', 'depot_fichier', 'association', 'classement'];
    $sumPoints = 0.0;
    foreach ($questions as $question) {
        if (!is_array($question) || !in_array($question['type'] ?? '', $questionTypes, true) || trim((string) ($question['enonce'] ?? '')) === '') {
            throw new HttpException('Les types et énoncés des questions sont obligatoires.');
        }
        $points = (float) ($question['points'] ?? 0);
        if ($points <= 0) {
            throw new HttpException('Chaque question doit avoir un barème supérieur à zéro.');
        }
        $sumPoints += $points;
    }
    if ($sumPoints > $maxScore) {
        throw new HttpException('Le total des points des questions dépasse la note maximale.');
    }
    if ($target === 'individus') {
        $placeholders = implode(',', array_fill(0, count($studentIds), '?'));
        $students = all($db, "SELECT * FROM inscrits WHERE id IN ({$placeholders}) AND statut = 'actif'", $studentIds);
        if (count($students) !== count($studentIds)) {
            throw new HttpException('Un ou plusieurs étudiants sont introuvables ou inactifs.');
        }
        foreach ($students as $student) {
            if ($student['filiere'] !== $filiere['nom'] || ($promotionId && (int) $student['promotion_id'] !== $promotionId)) {
                throw new HttpException('Les étudiants sélectionnés doivent appartenir à la filière et à la promotion choisies.');
            }
        }
    }

    $formateurId = $user['role'] === 'admin'
        ? (int) ($_POST['formateur_id'] ?: $user['id'])
        : (int) $user['id'];
    if ($formateurId !== (int) $user['id'] && !one($db, 'SELECT id FROM users WHERE id = ? AND role = "formateur"', [$formateurId])) {
        throw new HttpException('Formateur responsable invalide.');
    }

    return transaction($db, function () use (
        $db, $examId, $user, $title, $filiereId, $promotionId, $subjectId, $formateurId,
        $opens, $closes, $duration, $maxScore, $coefficient, $passScore, $target, $class,
        $attemptLimit, $studentIds, $questions
    ): int {
        if ($examId !== null) {
            $exam = authorize_exam($db, $user, $examId);
            if ($exam['statut'] !== 'brouillon' || one($db, 'SELECT id FROM compositions WHERE examen_id = ? LIMIT 1', [$examId])) {
                throw new HttpException('Seuls les brouillons sans composition peuvent être modifiés.', 409);
            }
        }
        $attributes = [
            $filiereId, $promotionId, $subjectId, $formateurId, $title,
            trim((string) ($_POST['instructions'] ?? '')) ?: null, str_replace('T', ' ', $opens) . ':00',
            str_replace('T', ' ', $closes) . ':00', $duration, $maxScore, $coefficient,
            $passScore, $_POST['type'] ?? 'theorique', $target, $class ?: null,
            $attemptLimit,
            isset($_POST['melanger_questions']) ? 1 : 0, isset($_POST['melanger_choix']) ? 1 : 0,
            isset($_POST['retour_questions']) ? 1 : 0, isset($_POST['afficher_note']) ? 1 : 0,
            isset($_POST['afficher_correction']) ? 1 : 0,
        ];
        if ($examId === null) {
            execute(
                $db,
                'INSERT INTO examens (filiere_id,promotion_id,matiere_id,formateur_id,titre,instructions,ouvre_a,ferme_a,duree_minutes,note_maximale,coefficient,note_reussite,type,statut,cible,classe,tentatives_max,melanger_questions,melanger_choix,retour_questions,afficher_note,afficher_correction,created_at,updated_at)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,"brouillon",?,?,?,?,?,?,?,?,NOW(),NOW())',
                $attributes
            );
            $examId = (int) $db->lastInsertId();
        } else {
            execute(
                $db,
                'UPDATE examens SET filiere_id=?,promotion_id=?,matiere_id=?,formateur_id=?,titre=?,instructions=?,ouvre_a=?,ferme_a=?,duree_minutes=?,note_maximale=?,coefficient=?,note_reussite=?,type=?,cible=?,classe=?,tentatives_max=?,melanger_questions=?,melanger_choix=?,retour_questions=?,afficher_note=?,afficher_correction=?,updated_at=NOW() WHERE id=?',
                [...$attributes, $examId]
            );
        }
        $keep = [];
        foreach (array_values($questions) as $order => $question) {
            $type = (string) $question['type'];
            $options = preg_split('/\r\n|\r|\n/', trim((string) ($question['options'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);
            $options = array_values(array_filter(array_map('trim', $options), static fn ($value) => $value !== ''));
            $expectedText = trim((string) ($question['reponse_attendue'] ?? ''));
            $expected = in_array($type, ['choix_multiple', 'association', 'classement'], true)
                ? array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n|,/', $expectedText))))
                : $expectedText;
            if (in_array($type, ['choix_unique', 'choix_multiple'], true) && count($options) < 2) {
                throw new HttpException('Un QCM doit comporter au moins deux choix.');
            }
            if (in_array($type, ['choix_unique', 'reponse_courte', 'choix_multiple', 'vrai_faux'], true) && ($expected === '' || $expected === [])) {
                throw new HttpException('Renseigne la réponse correcte pour les questions auto-corrigées.');
            }
            if ($type === 'vrai_faux' && !in_array($expected, ['true', 'false'], true)) {
                throw new HttpException('La réponse vrai/faux doit être true ou false.');
            }
            if ($type === 'choix_unique' && !in_array($expected, $options, true)) {
                throw new HttpException('La bonne réponse doit correspondre à un choix.');
            }
            if ($type === 'choix_multiple' && array_diff($expected, $options)) {
                throw new HttpException('Les réponses correctes doivent figurer dans les choix.');
            }
            if (in_array($type, ['association', 'classement'], true) && !$expected) {
                throw new HttpException('Renseigne les réponses attendues pour cette question.');
            }
            $questionId = (int) ($question['id'] ?? 0);
            if ($questionId > 0) {
                $existing = one($db, 'SELECT * FROM questions WHERE id = ? AND examen_id = ?', [$questionId, $examId]);
                if (!$existing) {
                    throw new HttpException('Question invalide pour cette épreuve.');
                }
            }
            $values = [
                $type, trim((string) $question['enonce']), trim((string) ($question['consigne'] ?? '')) ?: null,
                (float) $question['points'], $options ? json_encode($options, JSON_UNESCAPED_UNICODE) : null,
                json_encode($expected, JSON_UNESCAPED_UNICODE), $order,
            ];
            if ($questionId) {
                execute(
                    $db,
                    'UPDATE questions SET type=?,enonce=?,consigne=?,points=?,options=?,reponse_attendue=?,ordre=?,updated_at=NOW() WHERE id=?',
                    [...$values, $questionId]
                );
            } else {
                execute(
                    $db,
                    'INSERT INTO questions (examen_id,type,enonce,consigne,points,options,reponse_attendue,ordre,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,NOW(),NOW())',
                    [$examId, ...$values]
                );
                $questionId = (int) $db->lastInsertId();
            }
            $uploadedPath = save_question_file($examId, $order);
            if ($uploadedPath !== null) {
                execute($db, 'UPDATE questions SET fichier = ? WHERE id = ?', [$uploadedPath, $questionId]);
            }
            $keep[] = $questionId;
        }
        $existingQuestions = all($db, 'SELECT id, fichier FROM questions WHERE examen_id = ?', [$examId]);
        foreach ($existingQuestions as $existingQuestion) {
            if (!in_array((int) $existingQuestion['id'], $keep, true)) {
                execute($db, 'DELETE FROM questions WHERE id = ?', [$existingQuestion['id']]);
                if ($existingQuestion['fichier']) {
                    $path = dirname(__DIR__) . '/storage/private/' . $existingQuestion['fichier'];
                    if (is_file($path)) {
                        unlink($path);
                    }
                }
            }
        }
        execute($db, 'DELETE FROM examen_inscrit WHERE examen_id = ?', [$examId]);
        if ($target === 'individus') {
            foreach ($studentIds as $studentId) {
                execute($db, 'INSERT INTO examen_inscrit (examen_id,inscrit_id) VALUES (?,?)', [$examId, $studentId]);
            }
        }
        return (int) $examId;
    });
}

function handle_post(PDO $db, ?array $user): void
{
    $action = (string) ($_POST['action'] ?? '');
    $returnTo = back_url();
    switch ($action) {
        case 'login':
            $email = email_value();
            $password = (string) ($_POST['password'] ?? '');
            $attempts = (int) ($_SESSION['login_attempts'] ?? 0);
            if ($attempts >= 10 && time() - (int) ($_SESSION['login_last'] ?? 0) < 60) {
                throw new HttpException('Trop de tentatives. Réessaie dans une minute.', 429);
            }
            $account = one($db, 'SELECT * FROM users WHERE email = ?', [$email]);
            if (!$account || !password_verify($password, $account['password'])) {
                $_SESSION['login_attempts'] = $attempts + 1;
                $_SESSION['login_last'] = time();
                throw new HttpException('Identifiants incorrects.', 401);
            }
            if ($account['role'] === 'etudiant' && !one($db, 'SELECT id FROM inscrits WHERE id = ? AND statut = "actif"', [$account['inscrit_id']])) {
                throw new HttpException('Ce compte étudiant est en attente ou suspendu. Contacte l’administration.', 403);
            }
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) $account['id'];
            unset($_SESSION['login_attempts'], $_SESSION['login_last']);
            flash('success', 'Connexion réussie.');
            redirect(url('dashboard'));

        case 'register_student':
            $firstName = required_string('prenom');
            $lastName = required_string('nom');
            $birthDate = valid_date((string) ($_POST['date_naissance'] ?? ''), true);
            $email = email_value();
            $password = (string) ($_POST['password'] ?? '');
            if (strlen($password) < 8 || $password !== (string) ($_POST['password_confirmation'] ?? '')) {
                throw new HttpException('Le mot de passe doit comporter au moins 8 caractères et les deux saisies doivent correspondre.');
            }
            $filiere = one($db, 'SELECT * FROM filieres WHERE nom = ? AND active = 1', [required_string('filiere')]);
            if (!$filiere) {
                throw new HttpException('Filière invalide.');
            }
            ensure_unique($db, 'users', 'email', $email);
            ensure_unique($db, 'inscrits', 'email', $email);
            $promotionId = ($_POST['promotion_id'] ?? '') !== '' ? positive_int('promotion_id') : null;
            if ($promotionId && !one($db, 'SELECT id FROM promotions WHERE id=? AND active=1', [$promotionId])) {
                throw new HttpException('Promotion invalide.');
            }
            transaction($db, function () use ($db, $firstName, $lastName, $birthDate, $email, $password, $filiere, $promotionId): void {
                execute(
                    $db,
                    'INSERT INTO inscrits (nom,prenom,date_naissance,filiere,montant_paye,matricule,email,telephone,promotion_id,classe,statut,created_at,updated_at)
                     VALUES (?,?,?,?,0,?,?,?,?,?,"en_attente",NOW(),NOW())',
                    [$lastName, $firstName, $birthDate, $filiere['nom'], next_matricule($db), $email, trim((string) ($_POST['telephone'] ?? '')) ?: null, $promotionId, trim((string) ($_POST['classe'] ?? '')) ?: null]
                );
                $studentId = (int) $db->lastInsertId();
                execute($db, 'INSERT INTO users (name,email,password,role,inscrit_id,created_at,updated_at) VALUES (?,?,?,"etudiant",?,NOW(),NOW())', [
                    $firstName . ' ' . $lastName, $email, password_hash($password, PASSWORD_DEFAULT), $studentId,
                ]);
            });
            flash('success', 'Demande enregistrée. L’accès sera ouvert après validation par l’administration.');
            redirect(url('login'));

        case 'logout':
            require_user($user);
            $_SESSION = [];
            session_regenerate_id(true);
            flash('success', 'Déconnexion réussie.');
            redirect(url('login'));

        case 'profile':
            $user = require_user($user);
            $name = required_string('name');
            $email = email_value();
            ensure_unique($db, 'users', 'email', $email, (int) $user['id']);
            if ($user['inscrit_id']) {
                ensure_unique($db, 'inscrits', 'email', $email, (int) $user['inscrit_id']);
            }
            $password = (string) ($_POST['password'] ?? '');
            if ($password !== '' && (strlen($password) < 8 || $password !== (string) ($_POST['password_confirmation'] ?? ''))) {
                throw new HttpException('Les mots de passe doivent correspondre et comporter au moins 8 caractères.');
            }
            transaction($db, function () use ($db, $user, $name, $email, $password): void {
                if ($password !== '') {
                    execute($db, 'UPDATE users SET name=?,email=?,password=?,updated_at=NOW() WHERE id=?', [$name, $email, password_hash($password, PASSWORD_DEFAULT), $user['id']]);
                } else {
                    execute($db, 'UPDATE users SET name=?,email=?,updated_at=NOW() WHERE id=?', [$name, $email, $user['id']]);
                }
                if ($user['inscrit_id']) {
                    $parts = preg_split('/\s+/', trim($name), 2);
                    execute($db, 'UPDATE inscrits SET prenom=?,nom=?,email=?,updated_at=NOW() WHERE id=?', [$parts[0], $parts[1] ?? $parts[0], $email, $user['inscrit_id']]);
                }
            });
            flash('success', 'Profil mis à jour.');
            redirect($returnTo);

        case 'student_create':
        case 'student_update':
            $user = require_role($user, ['admin']);
            $studentId = $action === 'student_update' ? positive_int('inscrit_id') : null;
            $firstName = required_string('prenom');
            $lastName = required_string('nom');
            $birthDate = valid_date((string) ($_POST['date_naissance'] ?? ''), true);
            $filiereName = required_string('filiere');
            if (!one($db, 'SELECT id FROM filieres WHERE nom = ?', [$filiereName])) {
                throw new HttpException('Filière invalide.');
            }
            $email = email_value();
            ensure_unique($db, 'inscrits', 'email', $email, $studentId);
            $linkedUser = $studentId ? one($db, 'SELECT * FROM users WHERE inscrit_id = ?', [$studentId]) : null;
            ensure_unique($db, 'users', 'email', $email, $linkedUser ? (int) $linkedUser['id'] : null);
            $password = (string) ($_POST['password'] ?? '');
            if (!$studentId && strlen($password) < 8) {
                throw new HttpException('Le mot de passe étudiant doit comporter au moins 8 caractères.');
            }
            if ($studentId && !$linkedUser && $password === '') {
                throw new HttpException('Définis un mot de passe pour créer son compte de connexion.');
            }
            $promotionId = ($_POST['promotion_id'] ?? '') === '' ? null : positive_int('promotion_id');
            $class = trim((string) ($_POST['classe'] ?? '')) ?: null;
            $phone = trim((string) ($_POST['telephone'] ?? '')) ?: null;
            $status = $studentId ? (string) ($_POST['statut'] ?? 'actif') : 'actif';
            if (!in_array($status, ['actif', 'suspendu', 'archive', 'en_attente'], true)) {
                throw new HttpException('Statut étudiant invalide.');
            }
            $paid = $studentId ? null : positive_int('montant_paye', true);
            $fee = one($db, 'SELECT montant FROM filieres WHERE nom = ?', [$filiereName]);
            if (!$studentId && $paid > (int) $fee['montant']) {
                throw new HttpException('Le premier paiement dépasse le coût de la filière.');
            }
            transaction($db, function () use ($db, $studentId, $firstName, $lastName, $birthDate, $filiereName, $email, $password, $promotionId, $class, $phone, $status, $paid, $fee, $linkedUser): void {
                if ($studentId) {
                    execute($db, 'UPDATE inscrits SET nom=?,prenom=?,date_naissance=?,filiere=?,email=?,telephone=?,promotion_id=?,classe=?,statut=?,updated_at=NOW() WHERE id=?', [
                        $lastName, $firstName, $birthDate, $filiereName, $email, $phone, $promotionId, $class, $status, $studentId,
                    ]);
                    $studentIdToUse = $studentId;
                } else {
                    execute($db, 'INSERT INTO inscrits (nom,prenom,date_naissance,filiere,montant_paye,matricule,email,telephone,promotion_id,classe,statut,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,NOW(),NOW())', [
                        $lastName, $firstName, $birthDate, $filiereName, $paid, next_matricule($db), $email, $phone, $promotionId, $class, $status,
                    ]);
                    $studentIdToUse = (int) $db->lastInsertId();
                }
                if ($linkedUser) {
                    if ($password !== '') {
                        execute($db, 'UPDATE users SET name=?,email=?,password=?,updated_at=NOW() WHERE id=?', [$firstName . ' ' . $lastName, $email, password_hash($password, PASSWORD_DEFAULT), $linkedUser['id']]);
                    } else {
                        execute($db, 'UPDATE users SET name=?,email=?,updated_at=NOW() WHERE id=?', [$firstName . ' ' . $lastName, $email, $linkedUser['id']]);
                    }
                } elseif ($password !== '') {
                    execute($db, 'INSERT INTO users (name,email,password,role,inscrit_id,created_at,updated_at) VALUES (?,?,?,"etudiant",?,NOW(),NOW())', [
                        $firstName . ' ' . $lastName, $email, password_hash($password, PASSWORD_DEFAULT), $studentIdToUse,
                    ]);
                }
                if (!$studentId && $paid > 0) {
                    execute($db, 'INSERT INTO paiements (inscrit_id,paye,montant_total,reste,created_at,updated_at) VALUES (?,?,?,?,NOW(),NOW())', [
                        $studentIdToUse, $paid, $fee['montant'], (int) $fee['montant'] - $paid,
                    ]);
                }
            });
            flash('success', $studentId ? 'Dossier étudiant mis à jour.' : 'Étudiant et compte créés.');
            redirect($returnTo);

        case 'student_import':
            require_role($user, ['admin']);
            if (!isset($_FILES['fichier']) || $_FILES['fichier']['error'] !== UPLOAD_ERR_OK || $_FILES['fichier']['size'] > 2 * 1024 * 1024) {
                throw new HttpException('Choisis un fichier CSV de 2 Mo maximum.');
            }
            $handle = fopen($_FILES['fichier']['tmp_name'], 'rb');
            if (!$handle) {
                throw new HttpException('Impossible de lire le fichier CSV.');
            }
            $sample = (string) fgets($handle);
            $delimiter = substr_count($sample, ';') > substr_count($sample, ',') ? ';' : ',';
            rewind($handle);
            $headers = fgetcsv($handle, 0, $delimiter);
            $headers = $headers ? array_map(static fn ($value) => trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $value)), $headers) : [];
            if (array_diff(['nom', 'prenom', 'date_naissance', 'filiere'], $headers)) {
                fclose($handle);
                throw new HttpException('Le CSV doit contenir nom, prenom, date_naissance et filiere.');
            }
            $rows = 0;
            transaction($db, function () use ($db, $handle, $headers, $delimiter, &$rows): void {
                while (($values = fgetcsv($handle, 0, $delimiter)) !== false) {
                    if (count($values) !== count($headers)) {
                        throw new HttpException('Une ligne du CSV ne correspond pas à son en-tête.');
                    }
                    $row = array_combine($headers, array_map(static fn ($value) => trim((string) $value), $values));
                    $date = valid_date((string) ($row['date_naissance'] ?? ''), true);
                    if (!one($db, 'SELECT id FROM filieres WHERE nom = ?', [$row['filiere'] ?? ''])) {
                        throw new HttpException('Filière inconnue dans le fichier CSV.');
                    }
                    $email = trim((string) ($row['email'] ?? '')) ?: null;
                    if ($email !== null) {
                        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                            throw new HttpException('Adresse courriel invalide dans le fichier CSV.');
                        }
                        ensure_unique($db, 'inscrits', 'email', $email);
                        ensure_unique($db, 'users', 'email', $email);
                    }
                    $promotionId = trim((string) ($row['promotion_id'] ?? '')) ?: null;
                    if ($promotionId !== null) {
                        if (!ctype_digit($promotionId) || !one($db, 'SELECT id FROM promotions WHERE id=?', [(int) $promotionId])) {
                            throw new HttpException('Promotion inconnue dans le fichier CSV.');
                        }
                        $promotionId = (int) $promotionId;
                    }
                    execute($db, 'INSERT INTO inscrits (nom,prenom,date_naissance,filiere,montant_paye,matricule,email,telephone,promotion_id,classe,statut,created_at,updated_at) VALUES (?,?,?,?,0,?,?,?,?,?,"actif",NOW(),NOW())', [
                        required_csv($row, 'nom'), required_csv($row, 'prenom'), $date, $row['filiere'],
                        next_matricule($db), $email, trim((string) ($row['telephone'] ?? '')) ?: null,
                        $promotionId, trim((string) ($row['classe'] ?? '')) ?: null,
                    ]);
                    $rows++;
                }
            });
            fclose($handle);
            if ($rows === 0) {
                throw new HttpException('Le CSV ne contient aucun étudiant.');
            }
            flash('success', $rows . ' étudiant(s) importé(s).');
            redirect($returnTo);

        case 'filiere_create':
        case 'filiere_update':
            require_role($user, ['admin']);
            $filiereId = $action === 'filiere_update' ? positive_int('filiere_id') : null;
            $name = required_string('nom');
            ensure_unique($db, 'filieres', 'nom', $name, $filiereId);
            $amount = positive_int('montant', true);
            $description = trim((string) ($_POST['description'] ?? '')) ?: null;
            $active = $filiereId === null || isset($_POST['active']) ? 1 : 0;
            if ($filiereId) {
                $old = one($db, 'SELECT nom FROM filieres WHERE id = ?', [$filiereId]);
                if (!$old) {
                    throw new HttpException('Filière introuvable.', 404);
                }
                transaction($db, function () use ($db, $filiereId, $name, $amount, $description, $active, $old): void {
                    execute($db, 'UPDATE filieres SET nom=?,montant=?,description=?,active=? WHERE id=?', [$name, $amount, $description, $active, $filiereId]);
                    if ($old['nom'] !== $name) {
                        execute($db, 'UPDATE inscrits SET filiere=? WHERE filiere=?', [$name, $old['nom']]);
                    }
                });
            } else {
                execute($db, 'INSERT INTO filieres (nom,montant,description,active,created_at,updated_at) VALUES (?,?,?,?,NOW(),NOW())', [$name, $amount, $description, $active]);
            }
            flash('success', $filiereId ? 'Filière mise à jour.' : 'Filière créée.');
            redirect($returnTo);

        case 'promotion_create':
        case 'promotion_update':
            require_role($user, ['admin']);
            $promotionId = $action === 'promotion_update' ? positive_int('promotion_id') : null;
            $name = required_string('nom', 120);
            $year = required_string('annee_academique', 20);
            $active = isset($_POST['active']) ? 1 : 0;
            if ($promotionId) {
                if (one($db, 'SELECT id FROM promotions WHERE nom=? AND annee_academique=? AND id<>?', [$name, $year, $promotionId])) {
                    throw new HttpException('Cette promotion existe déjà pour cette année académique.');
                }
                execute($db, 'UPDATE promotions SET nom=?,annee_academique=?,active=?,updated_at=NOW() WHERE id=?', [$name, $year, $active, $promotionId]);
            } else {
                if (one($db, 'SELECT id FROM promotions WHERE nom=? AND annee_academique=?', [$name, $year])) {
                    throw new HttpException('Cette promotion existe déjà pour cette année académique.');
                }
                execute($db, 'INSERT INTO promotions (nom,annee_academique,active,created_at,updated_at) VALUES (?,?,1,NOW(),NOW())', [$name, $year]);
            }
            flash('success', $promotionId ? 'Promotion mise à jour.' : 'Promotion créée.');
            redirect($returnTo);

        case 'subject_create':
        case 'subject_update':
            require_role($user, ['admin']);
            $subjectId = $action === 'subject_update' ? positive_int('matiere_id') : null;
            $filiereId = positive_int('filiere_id');
            if (!one($db, 'SELECT id FROM filieres WHERE id = ?', [$filiereId])) {
                throw new HttpException('Filière invalide.');
            }
            $name = required_string('nom');
            $description = trim((string) ($_POST['description'] ?? '')) ?: null;
            transaction($db, function () use ($db, $subjectId, $filiereId, $name, $description): void {
                if ($subjectId) {
                    execute($db, 'UPDATE matieres SET filiere_id=?,nom=?,description=?,updated_at=NOW() WHERE id=?', [$filiereId, $name, $description, $subjectId]);
                } else {
                    execute($db, 'INSERT INTO matieres (filiere_id,nom,description,created_at,updated_at) VALUES (?,?,?,NOW(),NOW())', [$filiereId, $name, $description]);
                    $subjectId = (int) $db->lastInsertId();
                }
                execute($db, 'DELETE FROM matiere_user WHERE matiere_id = ?', [$subjectId]);
                foreach (array_unique(array_map('intval', (array) ($_POST['formateurs'] ?? []))) as $teacherId) {
                    if (one($db, 'SELECT id FROM users WHERE id = ? AND role = "formateur"', [$teacherId])) {
                        execute($db, 'INSERT INTO matiere_user (matiere_id,user_id) VALUES (?,?)', [$subjectId, $teacherId]);
                    }
                }
            });
            flash('success', $subjectId ? 'Matière mise à jour.' : 'Matière créée.');
            redirect($returnTo);

        case 'account_create':
            require_role($user, ['admin']);
            $name = required_string('name');
            $email = email_value();
            ensure_unique($db, 'users', 'email', $email);
            $password = (string) ($_POST['password'] ?? '');
            $role = (string) ($_POST['role'] ?? '');
            if (strlen($password) < 8 || !in_array($role, ['formateur', 'surveillant'], true)) {
                throw new HttpException('Rôle invalide ou mot de passe trop court.');
            }
            transaction($db, function () use ($db, $name, $email, $password, $role): void {
                execute($db, 'INSERT INTO users (name,email,password,role,created_at,updated_at) VALUES (?,?,?,?,NOW(),NOW())', [
                    $name, $email, password_hash($password, PASSWORD_DEFAULT), $role,
                ]);
                $userId = (int) $db->lastInsertId();
                if ($role === 'formateur') {
                    foreach (array_unique(array_map('intval', (array) ($_POST['filieres'] ?? []))) as $filiereId) {
                        if (one($db, 'SELECT id FROM filieres WHERE id = ?', [$filiereId])) {
                            execute($db, 'INSERT INTO filiere_user (filiere_id,user_id) VALUES (?,?)', [$filiereId, $userId]);
                        }
                    }
                }
            });
            flash('success', 'Compte créé.');
            redirect($returnTo);

        case 'role_update':
            require_role($user, ['admin']);
            $accountId = positive_int('user_id');
            $role = (string) ($_POST['role'] ?? '');
            if (!in_array($role, ['formateur', 'surveillant'], true)) {
                throw new HttpException('Rôle invalide.');
            }
            if (!one($db, 'SELECT id FROM users WHERE id=? AND role<>"admin"', [$accountId])) {
                throw new HttpException('Compte introuvable ou rôle administrateur protégé.', 404);
            }
            execute($db, 'UPDATE users SET role=?,updated_at=NOW() WHERE id=? AND role <> "admin"', [$role, $accountId]);
            flash('success', 'Rôle mis à jour.');
            redirect($returnTo);

        case 'payment':
            require_role($user, ['admin']);
            $studentId = positive_int('inscrit_id');
            $amount = positive_int('paye');
            $student = one($db, 'SELECT * FROM inscrits WHERE id = ?', [$studentId]);
            $filiere = $student ? one($db, 'SELECT montant FROM filieres WHERE nom = ?', [$student['filiere']]) : null;
            if (!$student || !$filiere || (int) $student['montant_paye'] + $amount > (int) $filiere['montant']) {
                throw new HttpException('Étudiant invalide ou paiement supérieur au solde.');
            }
            $totalPaid = (int) $student['montant_paye'] + $amount;
            transaction($db, function () use ($db, $studentId, $amount, $filiere, $totalPaid): void {
                execute($db, 'INSERT INTO paiements (inscrit_id,paye,montant_total,reste,created_at,updated_at) VALUES (?,?,?,?,NOW(),NOW())', [
                    $studentId, $amount, $filiere['montant'], (int) $filiere['montant'] - $totalPaid,
                ]);
                execute($db, 'UPDATE inscrits SET montant_paye=?,updated_at=NOW() WHERE id=?', [$totalPaid, $studentId]);
            });
            flash('success', 'Paiement enregistré.');
            redirect($returnTo);

        case 'attendance':
            require_role($user, ['admin', 'surveillant']);
            $promotionId = positive_int('promotion_id');
            if (!one($db, 'SELECT id FROM promotions WHERE id=? AND active=1', [$promotionId])) {
                throw new HttpException('Promotion introuvable ou inactive.', 404);
            }
            $examSelection = (string) ($_POST['examen_id'] ?? '');
            $examId = null;
            $exam = null;
            if ($examSelection !== 'general') {
                $examId = filter_var($examSelection, FILTER_VALIDATE_INT);
                if ($examId === false || $examId < 1) {
                    throw new HttpException('Épreuve invalide.');
                }
                $examId = (int) $examId;
                $exam = one($db, 'SELECT * FROM examens WHERE id=? AND statut IN ("publie","termine")', [$examId]);
                if (!$exam) {
                    throw new HttpException('Épreuve introuvable ou indisponible.', 404);
                }
            }
            $students = attendance_candidates($db, $promotionId, $exam);
            if (!$students) {
                throw new HttpException('Aucun étudiant actif de cette promotion n’est ciblé par la sélection.');
            }
            $presentValues = $_POST['present'] ?? [];
            $incidents = $_POST['incidents'] ?? [];
            if (!is_array($presentValues) || !is_array($incidents)) {
                throw new HttpException('Les données de présence sont invalides.');
            }
            $presentIds = [];
            foreach ($presentValues as $presentValue) {
                if (!is_scalar($presentValue)) {
                    throw new HttpException('La liste des étudiants présents est invalide.');
                }
                $presentIds[(string) $presentValue] = true;
            }
            transaction($db, function () use ($db, $students, $presentIds, $incidents, $examId, $user): void {
                foreach ($students as $student) {
                    $studentId = (int) $student['id'];
                    $incidentValue = $incidents[(string) $studentId] ?? '';
                    if (!is_string($incidentValue)) {
                        throw new HttpException('Le commentaire d’incident est invalide.');
                    }
                    $incident = trim($incidentValue);
                    if (mb_strlen($incident) > 2000) {
                        throw new HttpException('Un commentaire d’incident dépasse la limite de 2000 caractères.');
                    }
                    $status = isset($presentIds[(string) $studentId]) ? 'present' : 'absent';
                    $existing = one(
                        $db,
                        'SELECT id FROM presences WHERE examen_id <=> ? AND inscrit_id=? ORDER BY id DESC LIMIT 1',
                        [$examId, $studentId]
                    );
                    if ($existing) {
                        execute($db, 'UPDATE presences SET date=CURDATE(),heure=CURTIME(),statut=?,incident=?,user_id=?,updated_at=NOW() WHERE id=?', [
                            $status, $incident !== '' ? $incident : null, $user['id'], $existing['id'],
                        ]);
                    } else {
                        execute($db, 'INSERT INTO presences (inscrit_id,examen_id,user_id,date,heure,statut,incident,created_at,updated_at) VALUES (?,?,?,CURDATE(),CURTIME(),?,?,NOW(),NOW())', [
                            $studentId, $examId, $user['id'], $status, $incident !== '' ? $incident : null,
                        ]);
                    }
                }
            });
            flash('success', 'Présences enregistrées pour ' . count($students) . ' étudiant(s).');
            redirect(url('attendance', ['examen_id' => $examId ?? 'general', 'promotion_id' => $promotionId]));

        case 'exam_create':
            $examId = store_exam($db, require_user($user));
            flash('success', 'Épreuve enregistrée en brouillon.');
            redirect(url('exam_show', ['id' => $examId]));

        case 'exam_update':
            $examId = positive_int('examen_id');
            store_exam($db, require_user($user), $examId);
            flash('success', 'Brouillon mis à jour.');
            redirect(url('exam_show', ['id' => $examId]));

        case 'exam_publish':
            $user = require_role($user, ['admin', 'formateur']);
            $exam = authorize_exam($db, $user, positive_int('examen_id'));
            if (!one($db, 'SELECT id FROM questions WHERE examen_id = ? LIMIT 1', [$exam['id']])) {
                throw new HttpException('Ajoute au moins une question avant publication.');
            }
            if ($exam['statut'] === 'termine') {
                throw new HttpException('Cette épreuve est terminée.');
            }
            execute($db, 'UPDATE examens SET statut="publie",updated_at=NOW() WHERE id=?', [$exam['id']]);
            flash('success', 'Épreuve publiée.');
            redirect($returnTo);

        case 'exam_delete':
            $user = require_role($user, ['admin', 'formateur']);
            $exam = authorize_exam($db, $user, positive_int('examen_id'));
            if (one($db, 'SELECT id FROM compositions WHERE examen_id = ? LIMIT 1', [$exam['id']])) {
                throw new HttpException('Une épreuve ayant des compositions ne peut pas être supprimée.', 409);
            }
            execute($db, 'DELETE FROM examens WHERE id = ?', [$exam['id']]);
            flash('success', 'Épreuve supprimée.');
            redirect(url('exams'));

        case 'composition_start':
            $user = require_role($user, ['etudiant']);
            $student = student_for_user($db, $user);
            $exam = one($db, 'SELECT * FROM examens WHERE id = ?', [positive_int('examen_id')]);
            if (!$exam || $exam['statut'] !== 'publie' || !exam_is_targeted($db, $exam, $student)) {
                throw new HttpException('Épreuve indisponible.', 403);
            }
            $now = new DateTimeImmutable();
            if ($now < new DateTimeImmutable($exam['ouvre_a']) || $now >= new DateTimeImmutable($exam['ferme_a'])) {
                throw new HttpException('Cette épreuve n’est pas ouverte.');
            }
            $composition = one($db, 'SELECT * FROM compositions WHERE examen_id=? AND inscrit_id=? AND statut="en_cours" ORDER BY id DESC LIMIT 1', [$exam['id'], $student['id']]);
            if (!$composition) {
                $count = one($db, 'SELECT COUNT(*) AS n FROM compositions WHERE examen_id=? AND inscrit_id=?', [$exam['id'], $student['id']]);
                if ((int) $count['n'] >= (int) $exam['tentatives_max']) {
                    throw new HttpException('Nombre de tentatives autorisé atteint.', 403);
                }
                execute($db, 'INSERT INTO compositions (examen_id,inscrit_id,statut,consignes_acceptees,commencee_a,created_at,updated_at) VALUES (?,?,"en_cours",1,NOW(),NOW(),NOW())', [
                    $exam['id'], $student['id'],
                ]);
                $compositionId = (int) $db->lastInsertId();
            } else {
                $compositionId = (int) $composition['id'];
            }
            redirect(url('composition', ['id' => $compositionId]));

        case 'save_answer':
            $user = require_role($user, ['etudiant']);
            $student = student_for_user($db, $user);
            $compositionId = positive_int('composition_id');
            $questionId = positive_int('question_id');
            $composition = one($db, 'SELECT * FROM compositions WHERE id=? AND inscrit_id=?', [$compositionId, $student['id']]);
            $question = one($db, 'SELECT * FROM questions WHERE id=? AND examen_id=?', [$questionId, $composition['examen_id'] ?? 0]);
            if (!$composition || !$question || $composition['statut'] !== 'en_cours') {
                throw new HttpException('Composition ou question invalide.', 403);
            }
            $exam = one($db, 'SELECT * FROM examens WHERE id=?', [$composition['examen_id']]);
            if (new DateTimeImmutable() >= composition_deadline($composition, $exam)) {
                submit_composition($db, $compositionId);
                throw new HttpException('Temps écoulé : la copie a été soumise automatiquement.', 409);
            }
            $answer = $_POST['reponse'] ?? null;
            if (is_string($answer)) {
                if (in_array($question['type'], ['association', 'classement'], true)) {
                    $answer = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $answer)), static fn ($value) => $value !== ''));
                } else {
                    $decoded = json_decode($answer, true);
                    if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                        $answer = $decoded;
                    } else {
                        $answer = trim($answer);
                    }
                }
            }
            $content = $answer === null || $answer === '' ? null : json_encode($answer, JSON_UNESCAPED_UNICODE);
            $file = save_answer_file($compositionId);
            $existing = one($db, 'SELECT * FROM reponses WHERE composition_id=? AND question_id=?', [$compositionId, $questionId]);
            if ($existing) {
                execute($db, 'UPDATE reponses SET contenu=?,fichier=COALESCE(?,fichier),updated_at=NOW() WHERE id=?', [$content, $file, $existing['id']]);
            } else {
                execute($db, 'INSERT INTO reponses (composition_id,question_id,contenu,fichier,created_at,updated_at) VALUES (?,?,?,?,NOW(),NOW())', [$compositionId, $questionId, $content, $file]);
            }
            if (str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')) {
                header('Content-Type: application/json');
                echo json_encode(['saved' => true, 'saved_at' => date(DATE_ATOM)]);
                exit;
            }
            flash('success', 'Réponse enregistrée.');
            redirect($returnTo);

        case 'composition_submit':
            $user = require_role($user, ['etudiant']);
            $student = student_for_user($db, $user);
            $compositionId = positive_int('composition_id');
            $composition = one($db, 'SELECT * FROM compositions WHERE id=? AND inscrit_id=?', [$compositionId, $student['id']]);
            if (!$composition) {
                throw new HttpException('Composition introuvable.', 404);
            }
            submit_composition($db, $compositionId);
            $fresh = one($db, 'SELECT * FROM compositions WHERE id=?', [$compositionId]);
            flash('success', 'Copie soumise.');
            redirect(!empty($fresh['publiee_a']) ? url('result', ['id' => $compositionId]) : url('my_exams'));

        case 'grade':
            $user = require_role($user, ['admin', 'formateur']);
            $compositionId = positive_int('composition_id');
            $composition = one($db, 'SELECT * FROM compositions WHERE id=?', [$compositionId]);
            if (!$composition) {
                throw new HttpException('Copie introuvable.', 404);
            }
            $exam = authorize_exam($db, $user, (int) $composition['examen_id']);
            if (!in_array($composition['statut'], ['soumise', 'corrigee'], true)) {
                throw new HttpException('Cette copie ne peut pas encore être corrigée.', 409);
            }
            $manualQuestions = all(
                $db,
                'SELECT * FROM questions WHERE examen_id=? AND type NOT IN ("choix_unique","choix_multiple","vrai_faux","reponse_courte","association","classement")',
                [$exam['id']]
            );
            $manualTotal = 0.0;
            transaction($db, function () use ($db, $user, $composition, $manualQuestions, &$manualTotal): void {
                foreach ($manualQuestions as $question) {
                    $scoreText = $_POST['notes'][$question['id']] ?? '';
                    if ($scoreText === '' || !is_numeric($scoreText)) {
                        throw new HttpException('Attribue une note à chaque question à correction manuelle.');
                    }
                    $score = (float) $scoreText;
                    if ($score < 0 || $score > (float) $question['points']) {
                        throw new HttpException('Une note dépasse le barème de sa question.');
                    }
                    $manualTotal += $score;
                    $comment = trim((string) ($_POST['commentaires'][$question['id']] ?? '')) ?: null;
                    $response = one($db, 'SELECT id FROM reponses WHERE composition_id=? AND question_id=?', [$composition['id'], $question['id']]);
                    if ($response) {
                        execute($db, 'UPDATE reponses SET note=?,commentaire=?,updated_at=NOW() WHERE id=?', [$score, $comment, $response['id']]);
                    } else {
                        execute($db, 'INSERT INTO reponses (composition_id,question_id,note,commentaire,created_at,updated_at) VALUES (?,?,?,?,NOW(),NOW())', [$composition['id'], $question['id'], $score, $comment]);
                    }
                }
                execute($db, 'UPDATE compositions SET statut="corrigee",note_finale=?,commentaire_correction=?,corrigee_par=?,corrigee_a=NOW(),updated_at=NOW() WHERE id=?', [
                    (float) $composition['note_automatique'] + $manualTotal,
                    trim((string) ($_POST['commentaire_general'] ?? '')) ?: null,
                    $user['id'],
                    $composition['id'],
                ]);
            });
            flash('success', 'Copie corrigée.');
            redirect(url('grade_copy', ['id' => $compositionId]));

        case 'results_publish':
            $user = require_role($user, ['admin', 'formateur']);
            $exam = authorize_exam($db, $user, positive_int('examen_id'));
            if (new DateTimeImmutable() < new DateTimeImmutable($exam['ferme_a'])) {
                throw new HttpException('Les résultats ne peuvent pas être publiés avant la fermeture de l’épreuve.', 409);
            }
            submit_expired_compositions($db);
            if (one($db, 'SELECT id FROM compositions WHERE examen_id=? AND statut IN ("en_cours","soumise") LIMIT 1', [$exam['id']])) {
                throw new HttpException('Toutes les copies doivent être soumises et corrigées avant publication.', 409);
            }
            execute($db, 'UPDATE compositions SET publiee_a=NOW(),updated_at=NOW() WHERE examen_id=? AND statut="corrigee" AND publiee_a IS NULL', [$exam['id']]);
            execute($db, 'UPDATE examens SET statut="termine",updated_at=NOW() WHERE id=?', [$exam['id']]);
            flash('success', 'Résultats publiés aux étudiants.');
            redirect($returnTo);
    }
    throw new HttpException('Action inconnue.', 404);
}

function required_csv(array $row, string $key): string
{
    $value = trim((string) ($row[$key] ?? ''));
    if ($value === '') {
        throw new HttpException("La colonne CSV « {$key} » contient une valeur vide.");
    }
    return $value;
}

function handle_download(PDO $db, ?array $user, string $page): void
{
    if ($page === 'export_csv' || $page === 'export_pdf') {
        $user = require_role($user, ['admin', 'formateur']);
        $exam = authorize_exam($db, $user, (int) ($_GET['id'] ?? 0));
        $rows = all(
            $db,
            'SELECT c.*, i.nom, i.prenom, i.matricule FROM compositions c
             JOIN inscrits i ON i.id=c.inscrit_id WHERE c.examen_id=? AND c.publiee_a IS NOT NULL ORDER BY i.nom,i.prenom',
            [$exam['id']]
        );
        if ($page === 'export_csv') {
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="resultats-examen-' . (int) $exam['id'] . '.csv"');
            echo "\xEF\xBB\xBF";
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Matricule', 'Nom', 'Prénom', 'Note', 'Note maximale', 'Statut'], ';');
            foreach ($rows as $row) {
                fputcsv($output, [
                    $row['matricule'], $row['nom'], $row['prenom'], $row['note_finale'], $exam['note_maximale'],
                    (float) $row['note_finale'] >= (float) ($exam['note_reussite'] ?? 0) ? 'Admis' : 'Non admis',
                ], ';');
            }
            fclose($output);
            exit;
        }
        $html = '<h1>Résultats : ' . h($exam['titre']) . '</h1><table border="1" cellspacing="0" cellpadding="6"><tr><th>Matricule</th><th>Nom</th><th>Prénom</th><th>Note</th></tr>';
        foreach ($rows as $row) {
            $html .= '<tr><td>' . h($row['matricule']) . '</td><td>' . h($row['nom']) . '</td><td>' . h($row['prenom']) . '</td><td>' . h($row['note_finale']) . ' / ' . h($exam['note_maximale']) . '</td></tr>';
        }
        send_pdf($html, 'resultats-examen-' . (int) $exam['id'] . '.pdf');
    }

    if ($page === 'receipt_pdf') {
        $user = require_role($user, ['admin']);
        $studentId = (int) ($_GET['id'] ?? 0);
        $student = one($db, 'SELECT * FROM inscrits WHERE id=?', [$studentId]);
        $payment = one($db, 'SELECT * FROM paiements WHERE inscrit_id=? ORDER BY created_at DESC,id DESC LIMIT 1', [$studentId]);
        if (!$student || !$payment) {
            throw new HttpException('Aucun paiement disponible pour ce reçu.', 404);
        }
        $converter = new NumberToWords\NumberToWords();
        $amountWords = ucfirst($converter->getNumberTransformer('fr')->toWords((int) $payment['paye']));
        $html = '<h1>Reçu de paiement CFRII</h1><p>Étudiant : ' . h($student['prenom'] . ' ' . $student['nom']) . '</p>'
            . '<p>Matricule : ' . h($student['matricule']) . '</p><p>Montant : ' . h(number_format((int) $payment['paye'], 0, ',', ' ')) . ' FCFA</p>'
            . '<p>En lettres : ' . h($amountWords) . ' francs CFA</p><p>Reste à payer : ' . h(number_format((int) $payment['reste'], 0, ',', ' ')) . ' FCFA</p>'
            . '<p>Date : ' . h($payment['created_at']) . '</p>';
        send_pdf($html, 'recu-' . $studentId . '.pdf');
    }

    if ($page === 'result_pdf') {
        $user = require_role($user, ['etudiant']);
        $student = student_for_user($db, $user);
        $composition = one($db, 'SELECT c.*, e.titre,e.note_maximale,i.matricule FROM compositions c JOIN examens e ON e.id=c.examen_id JOIN inscrits i ON i.id=c.inscrit_id WHERE c.id=? AND c.inscrit_id=? AND c.publiee_a IS NOT NULL', [(int) ($_GET['id'] ?? 0), $student['id']]);
        if (!$composition) {
            throw new HttpException('Résultat introuvable.', 404);
        }
        $html = '<h1>Relevé de résultat</h1><p>Étudiant : ' . h($student['prenom'] . ' ' . $student['nom']) . '</p>'
            . '<p>Matricule : ' . h($student['matricule']) . '</p><p>Épreuve : ' . h($composition['titre']) . '</p>'
            . '<p>Note : ' . h($composition['note_finale']) . ' / ' . h($composition['note_maximale']) . '</p>'
            . '<p>Commentaire : ' . h($composition['commentaire_correction']) . '</p>';
        send_pdf($html, 'releve-' . $student['matricule'] . '-' . (int) $composition['id'] . '.pdf');
    }

    if ($page === 'question_file' || $page === 'response_file') {
        $user = require_user($user);
        if ($page === 'question_file') {
            $question = one($db, 'SELECT q.*,e.* FROM questions q JOIN examens e ON e.id=q.examen_id WHERE q.id=?', [(int) ($_GET['id'] ?? 0)]);
            if (!$question || !$question['fichier']) {
                throw new HttpException('Document introuvable.', 404);
            }
            if ($user['role'] === 'etudiant') {
                $student = student_for_user($db, $user);
                $exam = one($db, 'SELECT * FROM examens WHERE id=?', [$question['examen_id']]);
                $composition = one($db, 'SELECT * FROM compositions WHERE examen_id=? AND inscrit_id=? AND statut="en_cours" ORDER BY id DESC LIMIT 1', [$exam['id'], $student['id']]);
                if (!$composition || !exam_is_targeted($db, $exam, $student) || new DateTimeImmutable() >= composition_deadline($composition, $exam)) {
                    throw new HttpException('Document accessible uniquement pendant la composition.', 403);
                }
            } else {
                authorize_exam($db, $user, (int) $question['examen_id']);
            }
            $relative = $question['fichier'];
        } else {
            $user = require_role($user, ['admin', 'formateur']);
            $response = one($db, 'SELECT r.fichier,c.examen_id FROM reponses r JOIN compositions c ON c.id=r.composition_id WHERE r.id=?', [(int) ($_GET['id'] ?? 0)]);
            if (!$response || !$response['fichier']) {
                throw new HttpException('Remise introuvable.', 404);
            }
            authorize_exam($db, $user, (int) $response['examen_id']);
            $relative = $response['fichier'];
        }
        $path = dirname(__DIR__) . '/storage/private/' . $relative;
        if (!is_file($path)) {
            throw new HttpException('Fichier absent du stockage.', 404);
        }
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . basename($path) . '"');
        header('Content-Length: ' . filesize($path));
        readfile($path);
        exit;
    }
}

function send_pdf(string $html, string $filename): never
{
    $pdf = new Dompdf\Dompdf();
    $pdf->loadHtml('<meta charset="UTF-8"><style>body{font-family:DejaVu Sans,sans-serif}</style>' . $html, 'UTF-8');
    $pdf->setPaper('A4');
    $pdf->render();
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    echo $pdf->output();
    exit;
}
