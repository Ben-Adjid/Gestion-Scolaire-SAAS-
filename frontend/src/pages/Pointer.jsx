import { useCallback, useEffect, useState } from 'react'
import { absencesEnseignantsApi, pointagesApi } from '../api/endpoints'
import PageHeader from '../components/PageHeader'
import Alert from '../components/Alert'
import Spinner from '../components/Spinner'
import EmptyState from '../components/EmptyState'
import { useToast } from '../components/Toast'
import { Field, Input, Select } from '../components/Field'

// Rafraîchit l'état des fenêtres de pointage : un pointage s'ouvre sans recharger la page.
const INTERVALLE_MS = 60000

const LIBELLES = {
  debut: { titre: 'Début du cours', pointe: 'Pointer le début' },
  fin: { titre: 'Fin du cours', pointe: 'Pointer la fin' },
}

function badgeStatut(type, pointage) {
  const retard = pointage.statut === 'retard'
  if (type === 'fin') return retard ? 'Fin pointée en retard' : 'Fin pointée à l’heure'
  return retard ? 'Pointé en retard' : 'Pointé à l’heure'
}

export default function Pointer() {
  const toast = useToast()
  const [cours, setCours] = useState([])
  const [code, setCode] = useState(null)
  const [maintenant, setMaintenant] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState(null)
  const [pointingKey, setPointingKey] = useState(null)
  const [codeSaisi, setCodeSaisi] = useState('')

  const [signalType, setSignalType] = useState('absence')
  const [signalMotif, setSignalMotif] = useState('')
  const [signalLoading, setSignalLoading] = useState(false)

  const getPosition = () =>
    new Promise((resolve) => {
      if (!navigator.geolocation) {
        resolve(null)
        return
      }
      navigator.geolocation.getCurrentPosition(
        (pos) => resolve({ latitude: pos.coords.latitude, longitude: pos.coords.longitude }),
        () => resolve(null),
        { enableHighAccuracy: true, timeout: 8000 }
      )
    })

  const fetchCours = useCallback(async () => {
    setError(null)
    try {
      const res = await pointagesApi.aujourdhui()
      setCours(res.data.cours)
      setCode(res.data.code)
      setMaintenant(res.data.maintenant)
    } catch (err) {
      setError(err.message)
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    fetchCours()
    const timer = setInterval(fetchCours, INTERVALLE_MS)
    return () => clearInterval(timer)
  }, [fetchCours])

  const pointer = async (c, type) => {
    if (!codeSaisi.trim()) {
      toast.error('Saisissez votre code de pointage.')
      return
    }
    const key = `${c.emploi_du_temps_id}-${type}`
    setPointingKey(key)
    try {
      const pos = await getPosition()
      const res = await pointagesApi.store({
        emploi_du_temps_id: c.emploi_du_temps_id,
        type,
        code: codeSaisi.trim(),
        ...(pos || {}),
      })
      toast.success(res.data.message)
      fetchCours()
    } catch (err) {
      toast.error(err.message)
    } finally {
      setPointingKey(null)
    }
  }

  const signaler = async (e) => {
    e.preventDefault()
    setSignalLoading(true)
    try {
      const res = await absencesEnseignantsApi.create({
        type: signalType,
        motif: signalMotif || null,
        date: new Date().toISOString().slice(0, 10),
      })
      toast.success(res.data.message)
      setSignalMotif('')
    } catch (err) {
      toast.error(err.message)
    } finally {
      setSignalLoading(false)
    }
  }

  const now = new Date()

  // Un créneau pointable (début ou fin) : bouton, ou message d'attente / de fenêtre fermée.
  const actionPointage = (c, type) => {
    const p = c[type]
    const key = `${c.emploi_du_temps_id}-${type}`

    if (p.etat === 'pointe') {
      return (
        <span className={`badge ${p.pointage.statut === 'retard' ? 'badge--amber' : 'badge--success'}`}>
          {badgeStatut(type, p.pointage)} • {p.pointage.heure}
        </span>
      )
    }
    if (p.etat === 'ouvert') {
      return (
        <button
          type="button"
          className="btn btn--primary"
          onClick={() => pointer(c, type)}
          disabled={pointingKey === key || !codeSaisi.trim()}
        >
          {pointingKey === key ? 'Pointage…' : LIBELLES[type].pointe}
        </button>
      )
    }
    if (p.etat === 'bloque') {
      return <span className="muted">Pointez d’abord le début du cours</span>
    }
    if (p.etat === 'a_venir') {
      return <span className="muted">Ouvert à partir de {p.ouverture}</span>
    }
    return <span className="badge badge--danger">Non pointé (fenêtre fermée à {p.fermeture})</span>
  }

  return (
    <div>
      <PageHeader
        title="Pointer"
        subtitle={`Vos cours du jour — ${now.toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long' })}`}
      />

      {error && <Alert>{error}</Alert>}

      <div className="card u-max-width-560 u-margin-bottom-16">
        <div className="card-header">
          <h2>Votre pointage</h2>
        </div>
        <div className="card-body">
          {code && (
            <p className="u-margin-bottom-12">
              Votre code de pointage : <span className="badge badge--neutral u-font-size-16 u-font-weight-700">{code}</span>
            </p>
          )}
          <Field label="Code de pointage" htmlFor="pointage-code" required hint="Saisissez le code ci-dessus avant chaque pointage.">
            <Input
              id="pointage-code"
              value={codeSaisi}
              onChange={(e) => setCodeSaisi(e.target.value)}
              autoComplete="off"
              placeholder="Ex : P-AB12CD"
            />
          </Field>
          {maintenant && (
            <p className="field-hint u-margin-top-8">
              Heure actuelle (serveur) : <strong>{maintenant}</strong>
            </p>
          )}
        </div>
      </div>

      <div className="info-panel u-margin-bottom-16">
        <strong>Comment pointer ?</strong>
        <ol className="u-margin-8px-0-0-18px u-line-height-1-6">
          <li>Repérez votre cours ci-dessous : matière, classe et horaire prévu.</li>
          <li>Pointez le <strong>début</strong> du cours dans les 15 minutes autour de l’heure de début.</li>
          <li>Pointez la <strong>fin</strong> du cours dans les 15 minutes autour de l’heure de fin.</li>
          <li>Autorisez la localisation si le navigateur la demande.</li>
        </ol>
      </div>

      <div className="card">
        <div className="card-header">
          <h2>Mes cours d’aujourd’hui</h2>
        </div>
        <div className="card-body">
          {!loading && cours.some((c) => c.fin?.pointable && !c.fin?.pointage) && (
            <div className="alert alert--warning" role="status">
              <span className="alert-text">
                Un cours est terminé : pensez à pointer sa <strong>fin</strong> (la fenêtre est ouverte autour de l’heure de fin).
              </span>
            </div>
          )}
          {loading ? (
            <div className="page-loader"><Spinner /></div>
          ) : cours.length === 0 ? (
            <EmptyState
              title="Aucun cours aujourd’hui"
              description="Votre emploi du temps ne contient aucun cours pour aujourd’hui. Si c’est une erreur, demandez à l’administration de vérifier votre emploi du temps."
            />
          ) : (
            <div className="pointer-list">
              {cours.map((c) => (
                <div key={c.emploi_du_temps_id} className="pointer-course">
                  <div className="pointer-course-info">
                    <strong>{c.matiere}</strong>
                    <span>Classe : <strong>{c.classe}</strong></span>
                    <span className="muted">Horaire prévu : {c.heure_debut} → {c.heure_fin}</span>
                  </div>
                  <div className="pointer-course-action">
                    <div className="u-display-flex u-align-items-center u-gap-12 u-margin-bottom-8">
                      <span className="u-min-width-120">{LIBELLES.debut.titre} ({c.debut.heure_prevue})</span>
                      {actionPointage(c, 'debut')}
                    </div>
                    <div className="u-display-flex u-align-items-center u-gap-12">
                      <span className="u-min-width-120">{LIBELLES.fin.titre} ({c.fin.heure_prevue})</span>
                      {actionPointage(c, 'fin')}
                    </div>
                  </div>
                </div>
              ))}
            </div>
          )}
        </div>
      </div>

      <div className="card u-max-width-560 u-margin-top-20">
        <div className="card-header">
          <h2>Je ne peux pas venir</h2>
        </div>
        <div className="card-body">
          <p className="field-hint u-margin-bottom-14">
            Signalez votre absence ou votre retard à l’administration.
          </p>
          <form onSubmit={signaler} noValidate>
            <Field label="Type" htmlFor="signal-type" required>
              <Select id="signal-type" value={signalType} onChange={(e) => setSignalType(e.target.value)}>
                <option value="absence">Absence</option>
                <option value="retard">Retard</option>
              </Select>
            </Field>
            <Field label="Motif" htmlFor="signal-motif">
              <Input
                id="signal-motif"
                value={signalMotif}
                onChange={(e) => setSignalMotif(e.target.value)}
                placeholder="Ex : maladie, problème familial…"
              />
            </Field>
            <button type="submit" className="btn btn--ghost" disabled={signalLoading}>
              {signalLoading ? 'Envoi…' : 'Signaler'}
            </button>
          </form>
        </div>
      </div>
    </div>
  )
}
