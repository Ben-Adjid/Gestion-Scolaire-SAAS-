import { Navigate, Route, Routes, useLocation, useParams } from 'react-router-dom'
import MotDePasseOublie from './pages/MotDePasseOublie'
import Reinitialiser from './pages/Reinitialiser'
import ChangerMotDePasse from './pages/ChangerMotDePasse'
import { useAuth } from './context/AuthContext'
import AppLayout from './components/AppLayout'
import Login from './pages/Login'
import Landing from './pages/Landing'
import EspaceParent from './pages/EspaceParent'
import Dashboard from './pages/Dashboard'
import Classes from './pages/Classes'
import Enseignants from './pages/Enseignants'
import Etudiants from './pages/Etudiants'
import EtudiantSuivi from './pages/EtudiantSuivi'
import Matieres from './pages/Matieres'
import Notes from './pages/Notes'
import Inscriptions from './pages/Inscriptions'
import Bulletins from './pages/Bulletins'
import Palmares from './pages/Palmares'
import ConseilClasse from './pages/ConseilClasse'
import Utilisateurs from './pages/Utilisateurs'
import EmploiDuTemps from './pages/EmploiDuTemps'
import Parametres from './pages/Parametres'
import ElevesDifficulte from './pages/ElevesDifficulte'
import ClassesExamen from './pages/ClassesExamen'
import DossiersExamen from './pages/DossiersExamen'
import Audits from './pages/Audits'
import FraisScolaires from './pages/FraisScolaires'
import Pointer from './pages/Pointer'
import Presences from './pages/Presences'
import PresenceEnseignants from './pages/PresenceEnseignants'
import Messages from './pages/Messages'
import SuperAdmin from './pages/SuperAdmin'
import Spinner from './components/Spinner'
import Justifications from './pages/Justifications'
import Analyses from './pages/Analyses'
import Personnalisation from './pages/Personnalisation'
import AccesApi from './pages/AccesApi'
import Support from './pages/Support'
import Donnees from './pages/Donnees'
import Chatboard from './pages/Chatboard'
import Cgu from './pages/Cgu'
import SortiesParent from './pages/SortiesParent'
import NotificationsParent from './pages/NotificationsParent'
import AutorisationsSortie from './pages/AutorisationsSortie'
import RendezVousParent from './pages/RendezVousParent'
import RendezVous from './pages/RendezVous'
import Actualites from './pages/Actualites'
import PlanningExamens from './pages/PlanningExamens'
import Securite from './pages/Securite'
import Depenses from './pages/Depenses'
import Appels from './pages/Appels'
import Calendrier from './pages/Calendrier'
import Archives from './pages/Archives'
import CahierTexte from './pages/CahierTexte'

function ProtectedRoute({ children }) {
  const { user, loading } = useAuth()
  const { pathname } = useLocation()

  if (loading) {
    return (
      <div className="page-loader">
        <Spinner />
      </div>
    )
  }

  if (!user) {
    return <Navigate to="/accueil" replace />
  }

  // Mot de passe temporaire : seule la page de changement est accessible.
  if (user.doit_changer_mot_de_passe && pathname !== '/changer-mot-de-passe') {
    return <Navigate to="/changer-mot-de-passe" replace />
  }

  return children
}

function RoleRoute({ roles, children }) {
  const { user } = useAuth()

  if (roles && user?.role !== 'super_admin' && !roles.includes(user?.role)) {
    return <Navigate to="/" replace />
  }

  return children
}

// Outils de la plateforme : /super-admin/annonces, support, journal, erreurs.
function SuperAdminRoute() {
  const { section } = useParams()
  const sections = ['annonces', 'support', 'journal', 'erreurs', 'sante']
  return <SuperAdmin section={sections.includes(section) ? section : 'annonces'} />
}

function HomeRedirect() {
  const { user } = useAuth()

  if (user?.role === 'parent') return <Navigate to="/espace-parent" replace />

  // Le super admin arrive sur la vue plateforme (c'est le composant Dashboard qui la choisit).
  return <Dashboard />
}

export default function App() {
  return (
    <Routes>
      <Route path="/accueil" element={<Landing />} />
      <Route path="/login" element={<Login />} />
      <Route path="/cgu" element={<Cgu />} />
      <Route path="/mot-de-passe-oublie" element={<MotDePasseOublie />} />
      <Route path="/reinitialiser" element={<Reinitialiser />} />
      <Route
        path="/changer-mot-de-passe"
        element={
          <ProtectedRoute>
            <ChangerMotDePasse />
          </ProtectedRoute>
        }
      />
      <Route
        path="/"
        element={
          <ProtectedRoute>
            <AppLayout />
          </ProtectedRoute>
        }
      >
        <Route index element={<HomeRedirect />} />
        <Route
          path="classes"
          element={
            <RoleRoute roles={['admin', 'proviseur', 'censeur', 'cpe', 'secretaire']}>
              <Classes />
            </RoleRoute>
          }
        />
        <Route
          path="enseignants"
          element={
            <RoleRoute roles={['admin', 'proviseur']}>
              <Enseignants />
            </RoleRoute>
          }
        />
        <Route
          path="etudiants"
          element={
            <RoleRoute roles={['admin', 'proviseur', 'censeur', 'cpe', 'surveillant', 'enseignant', 'secretaire', 'gestionnaire', 'agent_comptable']}>
              <Etudiants />
            </RoleRoute>
          }
        />
        <Route
          path="etudiants/:id/suivi"
          element={
            <RoleRoute roles={['admin', 'proviseur', 'censeur', 'cpe']}>
                <EtudiantSuivi />
            </RoleRoute>
          }
        />
        <Route
          path="matieres"
          element={
            <RoleRoute roles={['admin', 'proviseur', 'censeur', 'enseignant']}>
              <Matieres />
            </RoleRoute>
          }
        />
        <Route
          path="notes"
          element={
            <RoleRoute roles={['admin', 'proviseur', 'censeur', 'enseignant']}>
              <Notes />
            </RoleRoute>
          }
        />
        <Route
          path="inscriptions"
          element={
            <RoleRoute roles={['admin', 'proviseur', 'secretaire']}>
              <Inscriptions />
            </RoleRoute>
          }
        />
        <Route
          path="bulletins"
          element={
            <RoleRoute roles={['admin', 'proviseur', 'censeur', 'cpe']}>
              <Bulletins />
            </RoleRoute>
          }
        />
        <Route
          path="espace-parent"
          element={
            <RoleRoute roles={['parent']}>
                <EspaceParent />
            </RoleRoute>
          }
        />
        <Route
          path="conseil-classe"
          element={
            <RoleRoute roles={['admin', 'proviseur', 'censeur']}>
                <ConseilClasse />
            </RoleRoute>
          }
        />
        <Route
          path="palmares"
          element={
            <RoleRoute roles={['admin', 'proviseur', 'censeur', 'cpe']}>
              <Palmares />
            </RoleRoute>
          }
        />
        <Route
          path="utilisateurs"
          element={
            <RoleRoute roles={['admin', 'proviseur', 'super_admin']}>
              <Utilisateurs />
            </RoleRoute>
          }
        />
        <Route
          path="emploi-du-temps"
          element={
            <RoleRoute roles={['admin', 'proviseur', 'censeur', 'enseignant', 'cpe', 'surveillant', 'secretaire']}>
              <EmploiDuTemps />
            </RoleRoute>
          }
        />
        <Route
          path="parametres"
          element={
            <RoleRoute roles={['admin', 'proviseur', 'super_admin']}>
              <Parametres />
            </RoleRoute>
          }
        />
        <Route
          path="presences"
          element={
            <RoleRoute roles={['admin', 'proviseur', 'censeur', 'cpe', 'surveillant', 'enseignant', 'secretaire']}>
              <Presences />
            </RoleRoute>
          }
        />
        <Route
          path="pointer"
          element={
            <RoleRoute roles={['enseignant']}>
                <Pointer />
            </RoleRoute>
          }
        />
        <Route
          path="presence-enseignants"
          element={
            <RoleRoute roles={['admin', 'proviseur', 'censeur']}>
                <PresenceEnseignants />
            </RoleRoute>
          }
        />
        <Route
          path="messages"
          element={
            <RoleRoute roles={['admin', 'proviseur', 'censeur', 'cpe', 'surveillant', 'enseignant', 'secretaire', 'gestionnaire', 'agent_comptable', 'responsable_it', 'super_admin']}>
              <Messages />
            </RoleRoute>
          }
        />
        <Route
          path="frais-scolaires"
          element={
            <RoleRoute roles={['admin', 'proviseur', 'gestionnaire', 'agent_comptable']}>
              <FraisScolaires />
            </RoleRoute>
          }
        />
        <Route
          path="eleves-difficulte"
          element={
            <RoleRoute roles={['admin', 'proviseur', 'censeur', 'cpe']}>
              <ElevesDifficulte />
            </RoleRoute>
          }
        />
        <Route
          path="examens"
          element={
            <RoleRoute roles={['admin', 'proviseur', 'censeur', 'enseignant']}>
                <ClassesExamen />
            </RoleRoute>
          }
        />
        <Route
          path="dossiers-examen"
          element={
            <RoleRoute roles={['admin', 'proviseur', 'censeur', 'cpe', 'secretaire']}>
                <DossiersExamen />
            </RoleRoute>
          }
        />
        <Route
          path="appels"
          element={
            <RoleRoute roles={['enseignant', 'admin', 'censeur', 'cpe', 'surveillant']}>
              <Appels />
            </RoleRoute>
          }
        />
        <Route
          path="depenses"
          element={
            <RoleRoute roles={['admin', 'proviseur', 'gestionnaire', 'agent_comptable']}>
                <Depenses />
            </RoleRoute>
          }
        />
        <Route
          path="securite"
          element={
            <RoleRoute roles={['admin', 'proviseur', 'censeur', 'cpe', 'surveillant', 'enseignant', 'secretaire', 'gestionnaire', 'agent_comptable', 'responsable_it', 'parent']}>
              <Securite />
            </RoleRoute>
          }
        />
        <Route
          path="calendrier"
          element={
            <RoleRoute roles={['admin', 'proviseur', 'censeur', 'cpe', 'surveillant', 'enseignant', 'secretaire', 'gestionnaire', 'agent_comptable', 'responsable_it', 'parent']}>
                <Calendrier />
            </RoleRoute>
          }
        />
        <Route
          path="archives"
          element={
            <RoleRoute roles={['admin']}>
                <Archives />
            </RoleRoute>
          }
        />
        <Route
          path="actualites"
          element={
            <RoleRoute roles={['admin', 'proviseur', 'censeur', 'cpe', 'surveillant', 'enseignant', 'secretaire', 'gestionnaire', 'agent_comptable', 'responsable_it', 'parent']}>
                <Actualites />
            </RoleRoute>
          }
        />
        <Route
          path="planning-examens"
          element={
            <RoleRoute roles={['admin', 'proviseur', 'censeur', 'cpe', 'surveillant', 'enseignant', 'secretaire']}>
                <PlanningExamens />
            </RoleRoute>
          }
        />
        <Route
          path="mes-sorties"
          element={
            <RoleRoute roles={['parent']}>
                <SortiesParent />
            </RoleRoute>
          }
        />
        <Route
          path="mes-notifications"
          element={
            <RoleRoute roles={['parent']}>
                <NotificationsParent />
            </RoleRoute>
          }
        />
        <Route
          path="autorisations-sortie"
          element={
            <RoleRoute roles={['admin', 'proviseur', 'censeur', 'cpe', 'surveillant', 'secretaire']}>
                <AutorisationsSortie />
            </RoleRoute>
          }
        />
        <Route
          path="mes-rendez-vous"
          element={
            <RoleRoute roles={['parent']}>
                <RendezVousParent />
            </RoleRoute>
          }
        />
        <Route
          path="rendez-vous"
          element={
            <RoleRoute roles={['enseignant', 'admin', 'proviseur', 'censeur', 'cpe']}>
                <RendezVous />
            </RoleRoute>
          }
        />
        <Route
          path="chatboard"
          element={
            <RoleRoute roles={['parent']}>
                <Chatboard />
            </RoleRoute>
          }
        />
        <Route
          path="cahier-texte"
          element={
            <RoleRoute roles={['enseignant', 'admin', 'proviseur', 'censeur', 'parent']}>
                <CahierTexte />
            </RoleRoute>
          }
        />
        <Route
          path="donnees"
          element={
            <RoleRoute roles={['admin', 'proviseur', 'secretaire']}>
              <Donnees />
            </RoleRoute>
          }
        />
        <Route
          path="justifications"
          element={
            <RoleRoute roles={['admin', 'proviseur', 'censeur', 'cpe']}>
                <Justifications />
            </RoleRoute>
          }
        />
        <Route
          path="analyses"
          element={
            <RoleRoute roles={['admin', 'proviseur', 'censeur']}>
                <Analyses />
            </RoleRoute>
          }
        />
        <Route
          path="personnalisation"
          element={
            <RoleRoute roles={['admin']}>
                <Personnalisation />
            </RoleRoute>
          }
        />
        <Route
          path="acces-api"
          element={
            <RoleRoute roles={['admin']}>
                <AccesApi />
            </RoleRoute>
          }
        />
        <Route
          path="support"
          element={
            <RoleRoute roles={['admin', 'proviseur']}>
                <Support />
            </RoleRoute>
          }
        />
        <Route
          path="audits"
          element={
            <RoleRoute roles={['admin', 'responsable_it', 'super_admin']}>
                <Audits />
            </RoleRoute>
          }
        />
        <Route
          path="super-admin/:section?"
          element={
            <RoleRoute roles={['super_admin']}>
              <SuperAdminRoute />
            </RoleRoute>
          }
        />
      </Route>
      <Route path="*" element={<Navigate to="/" replace />} />
    </Routes>
  )
}
