<?php

use App\Http\Controllers\Api\AnalyseController;
use App\Http\Controllers\Api\CahierTexteController;
use App\Http\Controllers\Api\ActualiteController;
use App\Http\Controllers\Api\ArchiveController;
use App\Http\Controllers\Api\DepenseController;
use App\Http\Controllers\Api\CalendrierController;
use App\Http\Controllers\Api\TwoFactorController;
use App\Http\Controllers\Api\ExamenPlanningController;
use App\Http\Controllers\Api\PresenceDuJourController;
use App\Http\Controllers\Api\ComptabiliteController;
use App\Http\Controllers\Api\GestionFraisController;
use App\Http\Controllers\Api\SyntheseNotesController;
use App\Http\Controllers\Api\AbsencesJourController;
use App\Http\Controllers\Api\DossiersIncompletsController;
use App\Http\Controllers\Api\ConnexionsController;
use App\Http\Controllers\Api\SanteController;
use App\Http\Controllers\Api\ImportExportController;
use App\Http\Controllers\Api\ApiTokenController;
use App\Http\Controllers\Api\SupportController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\AbsenceController;
use App\Http\Controllers\Api\AbsenceEnseignantController;
use App\Http\Controllers\Api\AppelController;
use App\Http\Controllers\Api\AssistantController;
use App\Http\Controllers\Api\AuditController;
use App\Http\Controllers\Api\BulletinController;
use App\Http\Controllers\Api\ClasseController;
use App\Http\Controllers\Api\ConformiteController;
use App\Http\Controllers\Api\JustificationController;
use App\Http\Controllers\Api\ParentController;
use App\Http\Controllers\Api\ConseilClasseController;
use App\Http\Controllers\Api\CreneauController;
use App\Http\Controllers\Api\ConvocationController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DossierExamenController;
use App\Http\Controllers\Api\DossierInscriptionController;
use App\Http\Controllers\Api\EmploiDuTempsController;
use App\Http\Controllers\Api\EnseignantController;
use App\Http\Controllers\Api\EtablissementController;
use App\Http\Controllers\Api\EtudiantController;
use App\Http\Controllers\Api\ExamenController;
use App\Http\Controllers\Api\FraisScolaireController;
use App\Http\Controllers\Api\InscriptionController;
use App\Http\Controllers\Api\MatiereController;
use App\Http\Controllers\Api\MessageController;
use App\Http\Controllers\Api\NoteController;
use App\Http\Controllers\Api\PalmaresController;
use App\Http\Controllers\Api\PointageController;
use App\Http\Controllers\Api\RegleController;
use App\Http\Controllers\Api\SuiviController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\SuperAdminController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Toutes les routes sont servies sous le préfixe /api.
|
*/

Route::post('/connexion/telephone/demander', [\App\Http\Controllers\Api\ConnexionTelephoneController::class, 'demander'])
    ->middleware('throttle:5,1')
    ->withoutMiddleware(['auth:sanctum']);
Route::post('/connexion/telephone/verifier', [\App\Http\Controllers\Api\ConnexionTelephoneController::class, 'verifier'])
    ->middleware('throttle:10,1')
    ->withoutMiddleware(['auth:sanctum']);
Route::post('/login', [AuthController::class, 'login'])
    ->middleware('throttle:5,1')
    ->withoutMiddleware(['auth:sanctum']);

// Référentiel public des pays pris en charge (aucune donnée personnelle).
Route::get('/pays', fn () => response()->json(
    collect(config('pays.liste'))->map(fn ($p, $code) => ['code' => $code] + $p)->values()
))->middleware('throttle:60,1')->withoutMiddleware(['auth:sanctum']);

// Mot de passe oublié : la réponse est identique, que le compte existe ou non.
Route::post('/mot-de-passe/oublie', [\App\Http\Controllers\Api\MotDePasseController::class, 'oublie'])
    ->middleware('throttle:5,1')
    ->withoutMiddleware(['auth:sanctum']);
Route::post('/mot-de-passe/activer', [\App\Http\Controllers\Api\MotDePasseController::class, 'activer'])
    ->middleware('throttle:10,1')
    ->withoutMiddleware(['auth:sanctum']);
Route::post('/mot-de-passe/reinitialiser', [\App\Http\Controllers\Api\MotDePasseController::class, 'reinitialiser'])
    ->middleware('throttle:10,1')
    ->withoutMiddleware(['auth:sanctum']);


Route::middleware(['auth:sanctum', 'enforce_tenant', 'reserve_parents', 'mot_de_passe_a_jour'])->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::get('/recherche', [\App\Http\Controllers\Api\RechercheController::class, 'index']);
    Route::post('/mot-de-passe/changer', [\App\Http\Controllers\Api\MotDePasseController::class, 'changer']);
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::get('/dashboard', [DashboardController::class, 'index']);
    Route::get('/palmares', [PalmaresController::class, 'index']);
    Route::post('/assistant', [AssistantController::class, 'chat']);
    Route::get('/regles', [RegleController::class, 'show']);
    Route::put('/regles', [RegleController::class, 'update']);
    Route::get('/etablissement', [EtablissementController::class, 'show']);
    Route::post('/etablissement', [EtablissementController::class, 'update']);
    Route::put('/etablissement/frais-inscription', [EtablissementController::class, 'fraisInscription'])->middleware('role:admin');

    Route::get('/absences/stats', [AbsenceController::class, 'stats']);
    Route::get('/absences/export-jour', [AbsencesJourController::class, 'exporter']);
    Route::apiResource('absences', AbsenceController::class);

    Route::get('/absences-enseignants/stats', [AbsenceEnseignantController::class, 'stats']);
    Route::get('/absences-enseignants', [AbsenceEnseignantController::class, 'index']);
    Route::post('/absences-enseignants', [AbsenceEnseignantController::class, 'store']);
    Route::delete('/absences-enseignants/{absenceEnseignant}', [AbsenceEnseignantController::class, 'destroy']);
    Route::get('/appels/en-attente', [AppelController::class, 'enAttente']);
    Route::get('/appels', [AppelController::class, 'index']);
    Route::post('/appels', [AppelController::class, 'store']);
    Route::post('/appels/{appel}/confirmer', [AppelController::class, 'confirmer']);

    Route::get('/convocations', [ConvocationController::class, 'index']);
    Route::post('/convocations', [ConvocationController::class, 'store']);
    Route::delete('/convocations/{convocation}', [ConvocationController::class, 'destroy']);

    // Pointage des enseignants.
    Route::middleware([])->group(function () {
        Route::get('/pointages/stats', [PointageController::class, 'stats']);
        Route::get('/pointages/aujourdhui', [PointageController::class, 'aujourdhui']);
        Route::get('/pointages', [PointageController::class, 'index']);
        Route::get('/pointages/par-cours', [PointageController::class, 'parCours']);
        Route::post('/pointages/manuel', [PointageController::class, 'manuel']);
        Route::post('/pointages', [PointageController::class, 'store']);
    });

    Route::get('/messages/stats', [MessageController::class, 'stats']);
    Route::get('/messages', [MessageController::class, 'index']);
    Route::post('/messages', [MessageController::class, 'store']);
    Route::post('/messages/{message}/lu', [MessageController::class, 'markAsRead']);
    Route::get('/messages/{message}/fichier', [MessageController::class, 'fichier']);
    Route::get('/messages/inbox', [MessageController::class, 'inbox']);
    Route::get('/messages/sent', [MessageController::class, 'sent']);

    Route::get('/frais-scolaires/rapprochement', [GestionFraisController::class, 'rapprochement'])
        ->middleware('role:admin,proviseur,gestionnaire,agent_comptable');
    Route::post('/frais-scolaires/relancer', [GestionFraisController::class, 'relancer'])
        ->middleware('role:admin');
    Route::get('/frais-scolaires/stats', [FraisScolaireController::class, 'stats']);
    Route::post('/frais-scolaires/bulk', [FraisScolaireController::class, 'bulkInit']);
    Route::get('/frais-scolaires/export', [FraisScolaireController::class, 'export']);
    Route::get('/frais-scolaires/relances', [ConformiteController::class, 'relances']);
    Route::post('/frais-scolaires/{frais}/relancer', [ConformiteController::class, 'relancerIndividuellement'])
        ;
    Route::get('/etudiants/{etudiant}/export-rgpd', [ConformiteController::class, 'exportEleve']);
    Route::get('/paiements/{paiement}/recu', [FraisScolaireController::class, 'recu']);
    Route::get('/frais-scolaires/{frais}/paiements', [FraisScolaireController::class, 'paiements']);
    Route::post('/frais-scolaires/{frais}/paiements', [FraisScolaireController::class, 'addPaiement']);
    Route::apiResource('frais-scolaires', FraisScolaireController::class)->parameters(['frais-scolaires' => 'frais']);
    Route::get('/eleves-difficulte', [SuiviController::class, 'enDifficulte']);
    Route::get('/etudiants/{etudiant}/suivi', [SuiviController::class, 'fiche'])
        ->middleware(['role:admin,proviseur,censeur,cpe']);
    Route::get('/examens', [ExamenController::class, 'index']);
    Route::get('/dossiers-examen', [DossierExamenController::class, 'index']);
    Route::get('/dossiers-examen/{etudiant}/fichiers/{type}', [DossierExamenController::class, 'fichier'])
        ->middleware(['role:admin,proviseur,censeur,cpe,secretaire']);
    Route::post('/dossiers-examen/{etudiant}', [DossierExamenController::class, 'store']);
    Route::get('/audits', [AuditController::class, 'index']);
    Route::get('/securite/connexions', [ConnexionsController::class, 'index']);
    Route::get('/analyses', [AnalyseController::class, 'index'])->middleware(['role:admin,proviseur,censeur']);
    Route::get('/comptabilite/synthese', [ComptabiliteController::class, 'synthese'])
        ->middleware(['perm_or_role:comptabilite.voir,admin,proviseur,gestionnaire,agent_comptable']);

    // Données : import CSV des élèves et exports (CSV compatible Excel).
    Route::get('/import/etudiants/modele', [ImportExportController::class, 'modeleEleves'])
        ->middleware('perm_or_role:eleves.importer,admin,secretaire');
    Route::post('/import/etudiants', [ImportExportController::class, 'importerEtudiants'])
        ->middleware('perm_or_role:eleves.importer,admin,secretaire');
    Route::get('/export/etudiants', [ImportExportController::class, 'exporterEtudiants'])
        ->middleware('perm_or_role:donnees.exporter,admin,secretaire,proviseur');
    Route::get('/export/notes', [ImportExportController::class, 'exporterNotes'])
        ->middleware('perm_or_role:donnees.exporter,admin,secretaire,proviseur');
    Route::get('/permissions', [UserController::class, 'catalogue']);

    // Calendrier scolaire (Standard) : lecture pour tous, saisie pour la direction.
    Route::get('/calendrier', [CalendrierController::class, 'index']);
    Route::post('/calendrier', [CalendrierController::class, 'store'])
        ->middleware(['role:admin,proviseur']);
    Route::delete('/calendrier/{evenement}', [CalendrierController::class, 'destroy'])
        ->middleware(['role:admin,proviseur']);

    // Archives annuelles scellées (Entreprise) : création, consultation, vérification. Aucune modification.
    Route::get('/archives', [ArchiveController::class, 'index'])->middleware(['role:admin']);
    Route::post('/archives', [ArchiveController::class, 'store'])->middleware(['role:admin']);
    Route::get('/archives/{archive}', [ArchiveController::class, 'show'])->middleware(['role:admin']);
    Route::get('/archives/{archive}/verifier', [ArchiveController::class, 'verifier'])->middleware(['role:admin']);

    // Dépenses (Entreprise) : salaires, fournitures, maintenance, transport.
    Route::get('/depenses/export', [DepenseController::class, 'export'])
        ->middleware(['role:admin,proviseur,gestionnaire,agent_comptable']);
    Route::get('/comptabilite/export', [ComptabiliteController::class, 'export'])
        ->middleware(['perm_or_role:comptabilite.voir,admin,proviseur,gestionnaire,agent_comptable']);
    Route::get('/depenses', [DepenseController::class, 'index'])
        ->middleware(['role:admin,proviseur,gestionnaire,agent_comptable']);
    Route::post('/depenses', [DepenseController::class, 'store'])
        ->middleware(['role:admin,proviseur,gestionnaire,agent_comptable']);
    Route::delete('/depenses/{depense}', [DepenseController::class, 'destroy'])
        ->middleware(['role:admin,proviseur,gestionnaire,agent_comptable']);

    // Double authentification du compte connecté.
    Route::get('/2fa/statut', [TwoFactorController::class, 'statut']);
    Route::post('/2fa/activer', [TwoFactorController::class, 'activer']);
    Route::post('/2fa/confirmer', [TwoFactorController::class, 'confirmer']);
    Route::post('/2fa/desactiver', [TwoFactorController::class, 'desactiver']);

    // Présence du jour en temps réel (VIP) : direction et vie scolaire.
    Route::get('/presence-du-jour', [PresenceDuJourController::class, 'index'])
        ->middleware(['role:admin,proviseur,censeur,cpe,secretaire']);

    // Planning des examens (VIP) : consultation pour l'équipe, saisie pour la direction.
    Route::get('/planning-examens', [ExamenPlanningController::class, 'index'])
        ->middleware(['role:admin,proviseur,censeur,cpe,surveillant,enseignant,secretaire']);
    Route::post('/planning-examens', [ExamenPlanningController::class, 'store'])
        ->middleware(['role:admin,proviseur,censeur']);
    Route::delete('/planning-examens/{epreuve}', [ExamenPlanningController::class, 'destroy'])
        ->middleware(['role:admin,proviseur,censeur']);

    // Fil d'actualité (VIP) : lecture pour tous les comptes de l'établissement, publication pour la direction.
    Route::get('/actualites', [ActualiteController::class, 'index']);
    Route::post('/actualites', [ActualiteController::class, 'store'])
        ->middleware(['role:admin,proviseur']);
    Route::delete('/actualites/{actualite}', [ActualiteController::class, 'destroy'])
        ->middleware(['role:admin,proviseur']);

    // Cahier de texte : enseignants (saisie), direction et parents (consultation).
    Route::get('/cahier-texte', [CahierTexteController::class, 'index'])
        ->middleware(['role:enseignant,admin,proviseur,censeur,parent']);
    Route::post('/cahier-texte', [CahierTexteController::class, 'store'])
        ->middleware(['role:enseignant']);
    Route::put('/cahier-texte/{cahier}', [CahierTexteController::class, 'update'])
        ->middleware(['role:enseignant']);
    Route::delete('/cahier-texte/{cahier}', [CahierTexteController::class, 'destroy'])
        ->middleware(['role:enseignant']);

    // Formule Entreprise : clés API et support prioritaire.
    Route::prefix('api-tokens')->group(function () {
        Route::get('/', [ApiTokenController::class, 'index']);
        Route::post('/', [ApiTokenController::class, 'store']);
        Route::delete('/{id}', [ApiTokenController::class, 'destroy']);
    });
    Route::prefix('support')->group(function () {
        Route::get('/', [SupportController::class, 'index']);
        Route::post('/', [SupportController::class, 'store']);
    });

    Route::get('/emploi-du-temps', [EmploiDuTempsController::class, 'index']);
    Route::apiResource('creneaux', CreneauController::class)->except(['show'])->parameters(['creneaux' => 'creneau']);

    // Le parent choisit de recevoir ou non ses reçus de paiement par e-mail.
    Route::put('/parent/recu-email', [\App\Http\Controllers\Api\PreferenceRecuController::class, 'enregistrer'])->middleware('role:parent');

    Route::prefix('parent')->group(function () {
        Route::get('/enfants', [ParentController::class, 'enfants']);
        Route::get('/enfants/{etudiant}/resume', [ParentController::class, 'resume']);
        Route::post('/enfants/{etudiant}/absences/{absence}/justifier', [ParentController::class, 'justifier']);
        Route::get('/justifications', [ParentController::class, 'mesJustifications']);
        // Notifications à la carte et autorisations de sortie signées.
        Route::get('/preferences-notifications', [\App\Http\Controllers\Api\AutorisationSortieController::class, 'preferences']);
        Route::put('/preferences-notifications', [\App\Http\Controllers\Api\AutorisationSortieController::class, 'enregistrerPreferences']);
        Route::get('/sorties', [\App\Http\Controllers\Api\AutorisationSortieController::class, 'mesSorties']);
        Route::post('/enfants/{etudiant}/sorties', [\App\Http\Controllers\Api\AutorisationSortieController::class, 'signer'])->middleware('throttle:20,1');
        Route::post('/sorties/{autorisation}/annuler', [\App\Http\Controllers\Api\AutorisationSortieController::class, 'annuler'])->whereNumber('autorisation');
        Route::get('/sorties/{autorisation}/document', [\App\Http\Controllers\Api\AutorisationSortieController::class, 'document'])->whereNumber('autorisation');
    });

    // Rendez-vous parents-professeurs.
    Route::prefix('parent')->group(function () {
        Route::get('/rendez-vous', [\App\Http\Controllers\Api\RendezVousController::class, 'mesRendezVous']);
        Route::get('/enfants/{etudiant}/enseignants', [\App\Http\Controllers\Api\RendezVousController::class, 'enseignantsDeLEnfant']);
        Route::post('/enfants/{etudiant}/rendez-vous', [\App\Http\Controllers\Api\RendezVousController::class, 'demander'])->middleware('throttle:20,1');
        Route::post('/rendez-vous/{rendezVous}/annuler', [\App\Http\Controllers\Api\RendezVousController::class, 'annuler'])->whereNumber('rendezVous');
    });
    Route::prefix('rendez-vous')->group(function () {
        Route::get('/', [\App\Http\Controllers\Api\RendezVousController::class, 'index']);
        Route::post('/{rendezVous}/confirmer', [\App\Http\Controllers\Api\RendezVousController::class, 'confirmer'])->whereNumber('rendezVous');
        Route::post('/{rendezVous}/refuser', [\App\Http\Controllers\Api\RendezVousController::class, 'refuser'])->whereNumber('rendezVous');
    });
    Route::prefix('autorisations-sortie')->group(function () {
        Route::get('/', [\App\Http\Controllers\Api\AutorisationSortieController::class, 'index']);
        Route::post('/{autorisation}/decision', [\App\Http\Controllers\Api\AutorisationSortieController::class, 'decider'])->whereNumber('autorisation');
        Route::post('/{autorisation}/sortie', [\App\Http\Controllers\Api\AutorisationSortieController::class, 'marquerSortie'])->whereNumber('autorisation');
        Route::get('/{autorisation}/document', [\App\Http\Controllers\Api\AutorisationSortieController::class, 'document'])->whereNumber('autorisation');
    });
    // Compte parent d'un élève déjà inscrit : création ou rattachement (frères et sœurs).
    Route::get('/etudiants/{etudiant}/parents', [EtudiantController::class, 'parents'])->middleware(['role:admin,proviseur,secretaire']);
    Route::post('/etudiants/{etudiant}/compte-parent', [EtudiantController::class, 'compteParent'])->middleware(['role:admin,proviseur,secretaire']);
    Route::post('/etudiants/{etudiant}/parents/{parent}', [ParentController::class, 'lier'])->middleware('role:admin,secretaire');
    Route::delete('/etudiants/{etudiant}/parents/{parent}', [ParentController::class, 'delier'])->middleware('role:admin,secretaire');
    Route::get('/justifications', [JustificationController::class, 'index']);
    Route::post('/justifications/{justification}/decision', [JustificationController::class, 'decider']);

    Route::get('/a-traiter', [\App\Http\Controllers\Api\ATraiterController::class, 'index'])->middleware('role:admin,proviseur,censeur,cpe');
    Route::get('/alertes', [DashboardController::class, 'alerts'])->middleware(['role:admin,proviseur,censeur,cpe']);
    Route::post('/alertes/{alert}/verifier', [DashboardController::class, 'acknowledgeAlert'])->middleware(['role:admin,proviseur,censeur,cpe']);

    Route::get('/classes/{classe}/conseil', [ConseilClasseController::class, 'prepare']);
    Route::get('/classes/{classe}/conseils', [ConseilClasseController::class, 'index']);
    Route::post('/classes/{classe}/conseils', [ConseilClasseController::class, 'store']);
    Route::get('/classes/{classe}/conseils/{conseil}', [ConseilClasseController::class, 'show']);
    Route::apiResource('emploi-du-temps', EmploiDuTempsController::class)->except(['index', 'show'])->parameters(['emploi-du-temps' => 'emploiDuTemps']);

    Route::apiResource('classes', ClasseController::class)->parameters(['classes' => 'classe']);
    Route::apiResource('enseignants', EnseignantController::class);
    Route::get('/etudiants/doublons', [EtudiantController::class, 'doublons'])
        ->middleware('role:admin,proviseur,censeur,secretaire');
    Route::get('/etudiants/lookup', [EtudiantController::class, 'lookup']);
    Route::get('/etudiants/dossiers-incomplets', [DossiersIncompletsController::class, 'index'])
        ->middleware('role:admin,proviseur,censeur,secretaire');
    Route::apiResource('etudiants', EtudiantController::class);
    Route::apiResource('matieres', MatiereController::class);
    Route::apiResource('inscriptions', InscriptionController::class);
    Route::get('/notes/synthese', [SyntheseNotesController::class, 'index']);
    Route::apiResource('notes', NoteController::class);
    Route::apiResource('users', UserController::class);

    Route::post('/notes/bulk', [NoteController::class, 'storeBulk']);
    Route::get('/etudiants/{etudiant}/bulletin', [BulletinController::class, 'show']);
    Route::get('/classes/{classe}/bulletins', [BulletinController::class, 'classe']);
    Route::get('/etudiants/{etudiant}/dossier', [DossierInscriptionController::class, 'show']);
    Route::get('/etudiants/{etudiant}/dossier/fichiers/{type}', [DossierInscriptionController::class, 'fichier']);
    Route::post('/etudiants/{etudiant}/dossier', [DossierInscriptionController::class, 'update']);

    // ── Outils de la plateforme (super administrateur) ─────────────
    Route::middleware('role:super_admin')->prefix('super-admin')->group(function () {
        Route::get('/sante', [SanteController::class, 'index']);
        Route::get('/journal', [SuperAdminController::class, 'journal']);
        Route::get('/erreurs', [SuperAdminController::class, 'erreurs']);
        Route::delete('/erreurs/{erreur}', [SuperAdminController::class, 'resoudreErreur'])->whereNumber('erreur');
        Route::post('/annonces', [SuperAdminController::class, 'annoncer']);
        Route::get('/support', [SuperAdminController::class, 'supportIndex']);
        Route::post('/support/{demande}', [SuperAdminController::class, 'supportRepondre']);
    });
});
