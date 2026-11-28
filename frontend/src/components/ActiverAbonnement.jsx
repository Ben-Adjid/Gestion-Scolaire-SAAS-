import { useState } from 'react'
import client from '../api/client'
import Modal from './Modal'
import Alert from './Alert'
import { Field, Input, Select } from './Field'
import { useToast } from './Toast'

const PLANS = [
  { value: 'standard', label: 'Standard', price: 25000 },
  { value: 'vip', label: 'VIP', price: 50000 },
  { value: 'entreprise', label: 'Entreprise', price: 100000 },
]

const MODES = [
  { value: 'virement', label: 'Virement bancaire' },
  { value: 'especes', label: 'Espèces' },
  { value: 'mobile_money', label: 'Mobile money' },
  { value: 'carte', label: 'Carte bancaire' },
]

const aujourdhui = () => new Date().toISOString().slice(0, 10)

// Ajoute un nombre de jours à une date au format AAAA-MM-JJ.
const ajouterJours = (date, jours) => {
  const d = new Date(`${date}T00:00:00`)
  d.setDate(d.getDate() + jours)
  return d.toISOString().slice(0, 10)
}

// Activation manuelle après un paiement reçu hors ligne. Pour prolonger, saisir une date de fin plus tardive.
export default function ActiverAbonnement({ etab, onClose, onDone }) {
  const toast = useToast()
  const prix = PLANS.find((p) => p.value === etab.plan)?.price || 0
  const [plan, setPlan] = useState(etab.plan || 'vip')
  const [dateDebut, setDateDebut] = useState(aujourdhui())
  const [dateFin, setDateFin] = useState(ajouterJours(aujourdhui(), 365))
  const [montant, setMontant] = useState(String(prix))
  const [mode, setMode] = useState('virement')
  const [reference, setReference] = useState('')
  const [envoi, setEnvoi] = useState(false)
  const [erreur, setErreur] = useState(null)

  const datesValides = dateDebut && dateFin && dateFin >= dateDebut

  const valider = async (ev) => {
    ev.preventDefault()
    setEnvoi(true)
    setErreur(null)
    try {
      const res = await client.post(`/super-admin/etablissements/${etab.id}/activer`, {
        plan,
        date_debut: dateDebut,
        date_fin: dateFin,
        montant: montant === '' ? null : Number(montant),
        mode_paiement: mode,
        reference: reference || null,
      })
      toast.success(res.data.message)
      onDone()
    } catch (err) {
      setErreur(err.message || 'L’activation n’a pas pu être enregistrée.')
    } finally {
      setEnvoi(false)
    }
  }

  return (
    <Modal
      open
      title={`Activer / prolonger : ${etab.nom}`}
      onClose={onClose}
      footer={
        <>
          <button type="button" className="btn btn--ghost" onClick={onClose} disabled={envoi}>Annuler</button>
          <button type="submit" form="activer-abonnement" className="btn btn--primary" disabled={envoi || !datesValides}>
            {envoi ? 'Enregistrement…' : 'Enregistrer'}
          </button>
        </>
      }
    >
      <form id="activer-abonnement" onSubmit={valider}>
        <p className="muted">
          Fin actuelle : {etab.abonnement_fin || 'aucune'}.
          {etab.acces_jusqu_au ? ` Accès jusqu’au ${etab.acces_jusqu_au} (délai de grâce de 3 jours).` : ''}
        </p>
        {erreur && <Alert>{erreur}</Alert>}
        <Field label="Formule" htmlFor="activer-plan">
          <Select id="activer-plan" value={plan} onChange={(e) => setPlan(e.target.value)}>
            {PLANS.map((p) => <option key={p.value} value={p.value}>{p.label}</option>)}
          </Select>
        </Field>
        <div className="form-grid">
          <Field label="Date de début de l’abonnement" htmlFor="activer-debut" required>
            <Input id="activer-debut" type="date" value={dateDebut} onChange={(e) => setDateDebut(e.target.value)} />
          </Field>
          <Field label="Date de fin" htmlFor="activer-fin" required error={!datesValides ? 'La date de fin doit être après la date de début.' : null}>
            <Input id="activer-fin" type="date" value={dateFin} onChange={(e) => setDateFin(e.target.value)} />
          </Field>
        </div>
        <Field label="Montant reçu (FCFA)" htmlFor="activer-montant" hint="Facultatif. Si renseigné, le paiement est enregistré avec sa période.">
          <Input id="activer-montant" type="number" min="0" value={montant} onChange={(e) => setMontant(e.target.value)} />
        </Field>
        <div className="form-grid">
          <Field label="Mode de paiement" htmlFor="activer-mode">
            <Select id="activer-mode" value={mode} onChange={(e) => setMode(e.target.value)}>
              {MODES.map((m) => <option key={m.value} value={m.value}>{m.label}</option>)}
            </Select>
          </Field>
          <Field label="Référence (facultatif)" htmlFor="activer-reference">
            <Input id="activer-reference" value={reference} onChange={(e) => setReference(e.target.value)} />
          </Field>
        </div>
      </form>
    </Modal>
  )
}
