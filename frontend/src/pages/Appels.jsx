import { useCallback, useEffect, useState } from 'react'
import { absencesApi, appelsApi, classesApi, etudiantsApi } from '../api/endpoints'
import PageHeader from '../components/PageHeader'
import Spinner from '../components/Spinner'
import EmptyState from '../components/EmptyState'
import Alert from '../components/Alert'
import { useToast } from '../components/Toast'
import { useAuth } from '../context/AuthContext'
import { Select } from '../components/Field'
import { aLeRole } from '../utils/roles'
import {
  classesMemorisees, elevesMemorises, estErreurReseau, memoriserClasses, memoriserEleves, mettreEnAttente,
} from '../utils/horsLigne'

const STATUTS = [
  { value: 'present', label: 'Présent', cls: 'appel-btn--present' },
  { value: 'absence', label: 'Absent', cls: 'appel-btn--absent' },
  { value: 'retard', label: 'Retard', cls: 'appel-btn--retard' },
]

export default function Appels() {
  const toast = useToast()
  const { user } = useAuth()
  const canConfirm = aLeRole(user?.role, ['admin', 'censeur', 'cpe'])
  const [classes, setClasses] = useState([])
  const [eleves, setEleves] = useState([])
  const [statuts, setStatuts] = useState({})
  const [appel, setAppel] = useState(null)

  const [classeId, setClasseId] = useState('')
  const [date, setDate] = useState(new Date().toISOString().slice(0, 10))
  const [loading, setLoading] = useState(false)
  const [saving, setSaving] = useState(false)
  const [confirming, setConfirming] = useState(false)
  const [error, setError] = useState(null)

  const locked = appel?.statut === 'valide' || appel?.statut === 'confirme'
  const confirme = appel?.statut === 'confirme'

  // Sans réseau, les données viennent du cache de l'appareil (mode hors ligne).
  const [horsLigne, setHorsLigne] = useState(false)

  useEffect(() => {
    classesApi
      .list({ per_page: 1000 })
      .then((res) => {
        setClasses(res.data.data)
        memoriserClasses(res.data.data)
      })
      .catch((err) => {
        if (estErreurReseau(err)) {
          setClasses(classesMemorisees())
          setHorsLigne(true)
        }
      })
  }, [])

  const fetchAppel = useCallback(async () => {
    if (!classeId) {
      setEleves([])
      setStatuts({})
      setAppel(null)
      return
    }
    setLoading(true)
    setError(null)
    try {
      const [studentsRes, absRes, appelRes] = await Promise.all([
        etudiantsApi.list({ classe_id: classeId, per_page: 1000 }),
        absencesApi.list({ classe_id: classeId, date, per_page: 1000 }),
        appelsApi.show({ classe_id: classeId, date }),
      ])

      const students = studentsRes.data.data
      setEleves(students)
      memoriserEleves(classeId, students)
      setHorsLigne(false)
      setAppel(appelRes.data)

      const map = {}
      students.forEach((e) => {
        map[e.id] = 'present'
      })
      absRes.data.data.forEach((a) => {
        map[a.etudiant_id] = a.type === 'retard' ? 'retard' : 'absence'
      })
      setStatuts(map)
    } catch (err) {
      if (estErreurReseau(err)) {
        // Hors ligne : liste d'élèves gardée sur l'appareil, tout le monde présent par défaut.
        const memorises = elevesMemorises(classeId)
        setHorsLigne(true)
        setEleves(memorises)
        setAppel(null)
        setStatuts(Object.fromEntries(memorises.map((e) => [e.id, 'present'])))
        if (memorises.length === 0) {
          setError('Pas de réseau, et cette classe n’a pas encore été ouverte sur cet appareil. Ouvrez-la une fois avec le réseau pour pouvoir faire l’appel hors ligne.')
        }
      } else {
        setError(err.message)
      }
    } finally {
      setLoading(false)
    }
  }, [classeId, date])

  useEffect(() => {
    fetchAppel()
  }, [fetchAppel])

  const setStatut = (etudiantId, statut) => {
    if (locked) return
    setStatuts((prev) => ({ ...prev, [etudiantId]: statut }))
  }

  const save = async (valider) => {
    if (!classeId || locked) return
    setSaving(true)
    try {
      const presences = eleves.map((e) => ({
        etudiant_id: e.id,
        statut: statuts[e.id] || 'present',
      }))
      const donnees = { classe_id: Number(classeId), date, valider, presences }
      if (!navigator.onLine) {
        mettreEnAttente(donnees)
        toast.success('Pas de réseau : l’appel est gardé sur cet appareil et partira dès le retour de la connexion.')
        return
      }
      try {
        const res = await appelsApi.save(donnees)
        toast.success(res.data.message)
        fetchAppel()
      } catch (err) {
        if (estErreurReseau(err)) {
          mettreEnAttente(donnees)
          toast.success('Connexion perdue : l’appel est gardé sur cet appareil et partira dès le retour du réseau.')
          return
        }
        throw err
      }
    } catch (err) {
      toast.error(err.message)
    } finally {
      setSaving(false)
    }
  }

  const compte = (s) => eleves.filter((e) => (statuts[e.id] || 'present') === s).length

  const confirmer = async () => {
    if (!appel) return
    setConfirming(true)
    try {
      const res = await appelsApi.confirmer(appel.id)
      toast.success(res.data.message)
      fetchAppel()
    } catch (err) {
      toast.error(err.message)
    } finally {
      setConfirming(false)
    }
  }

  return (
    <div>
      <PageHeader title="Faire l’appel" subtitle="Marquez présents, absents et retards pour la classe choisie." />
      <div className="toolbar">
        <Select value={classeId} onChange={(e) => setClasseId(e.target.value)} className="filter-select" aria-label="Choisir une classe">
          <option value="">— Choisir une classe —</option>
          {classes.map((c) => (
            <option key={c.id} value={c.id}>{c.nom} ({c.niveau})</option>
          ))}
        </Select>
        <input
          type="date"
          className="filter-input"
          value={date}
          onChange={(e) => setDate(e.target.value)}
          aria-label="Choisir la date"
        />
      </div>

      {error && <Alert>{error}</Alert>}
      {horsLigne && !error && (
        <div className="info-panel u-margin-bottom-12">
          <strong>Mode hors ligne.</strong> Vous pouvez faire l’appel : il sera envoyé automatiquement au retour du réseau.
        </div>
      )}

      {!classeId ? (
        <EmptyState title="Choisissez une classe" description="Sélectionnez une classe et une date pour faire l'appel." />
      ) : loading ? (
        <div className="page-loader"><Spinner /></div>
      ) : eleves.length === 0 ? (
        <EmptyState title="Aucun élève" description="Cette classe ne contient aucun élève." />
      ) : (
        <div className="card">
          <div className="card-body">
            {confirme ? (
              <Alert type="success" onClose={() => {}}>
                Appel confirmé{appel?.confirme_par ? ` par ${appel.confirme_par.name}` : ''}. Les absences sont comptabilisées au bulletin.
              </Alert>
            ) : locked ? (
              <Alert type="success" onClose={() => {}}>
                Appel validé{appel?.valide_par ? ` par ${appel.valide_par.name}` : ''}. Il n'est plus modifiable.
                {canConfirm && (
                  <div className="u-margin-top-10">
                    <button type="button" className="btn btn--primary btn--sm" onClick={confirmer} disabled={confirming}>
                      {confirming ? 'Confirmation…' : "Confirmer l'appel"}
                    </button>
                  </div>
                )}
              </Alert>
            ) : null}

            <div className="appel-summary">
              <span className="badge badge--success">Présents : {compte('present')}</span>
              <span className="badge badge--danger">Absents : {compte('absence')}</span>
              <span className="badge badge--amber">Retards : {compte('retard')}</span>
            </div>

            <div className="table-wrapper">
              <table className="table">
                <thead>
                  <tr>
                    <th>Élève</th>
                    <th>Matricule</th>
                    <th className="u-width-260">Statut</th>
                  </tr>
                </thead>
                <tbody>
                  {eleves.map((e) => {
                    const s = statuts[e.id] || 'present'
                    return (
                      <tr key={e.id}>
                        <td className="cell-strong">{e.prenom} {e.nom}</td>
                        <td className="cell-muted">{e.matricule || '—'}</td>
                        <td>
                          <div className="appel-buttons">
                            {STATUTS.map((opt) => (
                              <button
                                key={opt.value}
                                type="button"
                                disabled={locked}
                                className={`appel-btn ${opt.cls} ${s === opt.value ? 'appel-btn--active' : ''}`}
                                onClick={() => setStatut(e.id, opt.value)}
                              >
                                {opt.label}
                              </button>
                            ))}
                          </div>
                        </td>
                      </tr>
                    )
                  })}
                </tbody>
              </table>
            </div>

            {!locked && (
              <div className="bulk-actions">
                <button type="button" className="btn btn--ghost" onClick={() => save(false)} disabled={saving}>
                  {saving ? 'Enregistrement…' : 'Enregistrer (brouillon)'}
                </button>
                <button type="button" className="btn btn--primary" onClick={() => save(true)} disabled={saving}>
                  Valider et verrouiller
                </button>
              </div>
            )}
          </div>
        </div>
      )}
    </div>
  )
}
