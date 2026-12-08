import { useState } from 'react'
import client from '../api/client'
import PageHeader from '../components/PageHeader'
import SantePlateforme from '../components/SantePlateforme'
import { useToast } from '../components/Toast'
import { Field, Input } from '../components/Field'
import { SupportPlateformeCard } from '../components/SuperAdminCartes'
import JournalPlateformeCard from '../components/JournalPlateformeCard'
import ErreursServeurCard from '../components/ErreursServeurCard'

function AnnonceCard() {
  const toast = useToast()
  const [titre, setTitre] = useState('')
  const [contenu, setContenu] = useState('')
  const [envoi, setEnvoi] = useState(false)

  const envoyer = async (e) => {
    e.preventDefault()
    setEnvoi(true)
    try {
      const res = await client.post('/super-admin/annonces', { titre, contenu })
      toast.success(res.data.message)
      setTitre('')
      setContenu('')
    } catch (err) {
      toast.error(err.message)
    } finally {
      setEnvoi(false)
    }
  }

  return (
    <form className="card u-margin-bottom-16" onSubmit={envoyer}>
      <div className="card-header"><h2>Annonce à l’établissement</h2></div>
      <div className="card-body">
        <p className="muted u-margin-bottom-12">
          Un message de la plateforme, envoyé aux administrateurs de l’école.
        </p>
        <Field label="Titre" htmlFor="annonce-titre" required>
          <Input id="annonce-titre" value={titre} onChange={(e) => setTitre(e.target.value)} />
        </Field>
        <Field label="Message" htmlFor="annonce-contenu" required>
          <textarea id="annonce-contenu" className="input" rows={4} value={contenu} onChange={(e) => setContenu(e.target.value)} />
        </Field>
        <div className="form-actions">
          <button type="submit" className="btn btn--primary" disabled={envoi || !titre || !contenu}>
            {envoi ? 'Envoi…' : 'Envoyer l’annonce'}
          </button>
        </div>
      </div>
    </form>
  )
}

// Une section par entrée du menu « Plateforme ».
const TITRES = {
  annonces: ['Annonces', 'Messages de la plateforme aux administrateurs de l’école.'],
  support: ['Support', 'Demandes envoyées par l’école à la plateforme.'],
  journal: ['Journal de la plateforme', 'Toutes les actions faites par le super administrateur.'],
  erreurs: ['Erreurs serveur', 'Surveillance de la production : erreurs inattendues et nombre d’occurrences.'],
  sante: ['Santé de la plateforme', 'Comptes, connexions, échecs et erreurs des dernières 24 heures.'],
}

export default function SuperAdmin({ section = 'annonces' }) {
  const titre = TITRES[section] || TITRES.annonces

  return (
    <div>
      <PageHeader title={titre[0]} subtitle={titre[1]} />

      {section === 'annonces' && <AnnonceCard />}
      {section === 'support' && <SupportPlateformeCard />}
      {section === 'journal' && <JournalPlateformeCard />}
      {section === 'erreurs' && <ErreursServeurCard />}
      {section === 'sante' && <SantePlateforme />}
    </div>
  )
}
