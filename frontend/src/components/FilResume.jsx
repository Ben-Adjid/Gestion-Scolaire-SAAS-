import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import client from '../api/client'
import { useAuth } from '../context/AuthContext'
import { useEtablissement } from '../context/EtablissementContext'

const date = (valeur) => new Date(valeur).toLocaleDateString('fr-FR', { day: 'numeric', month: 'short' })

// Derniers messages du fil d'actualité, affichés sur le tableau de bord et dans l'espace parent.
export default function FilResume({ limite = 3, titre = 'Fil d’actualité' }) {
  const { user } = useAuth()
  const { etablissement } = useEtablissement()
  const [items, setItems] = useState(null)
  useEffect(() => {
    client.get('/actualites').then((res) => setItems(res.data.slice(0, limite))).catch(() => setItems([]))
  }, [limite])

  if (items === null) return null

  return (
    <section className="card u-margin-bottom-16">
      <div className="card-header resume-entete">
        <h2>{titre}</h2>
        <Link to="/actualites" className="btn btn--ghost btn--sm">Tout voir</Link>
      </div>
      <div className="card-body">
        {items.length === 0 && <p className="muted">Aucune publication pour le moment.</p>}
        {items.map((a) => (
          <article key={a.id} className="actualite-mini">
            <strong>{a.titre}</strong>
            <span className="muted">{date(a.created_at)} · {a.auteur?.name}</span>
          </article>
        ))}
      </div>
    </section>
  )
}
