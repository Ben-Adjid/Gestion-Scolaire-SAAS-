import { useCallback, useEffect, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { useAuth } from '../context/AuthContext'
import { useEtablissement } from '../context/EtablissementContext'
import { ChampsParent, IdentifiantsParent, PARENT_VIDE, parentAEnvoyer } from '../components/CompteParent'
import { classesApi, etudiantsApi, exportApi, telecharger } from '../api/endpoints'
import PageHeader from '../components/PageHeader'
import Modal from '../components/Modal'
import ConfirmDialog from '../components/ConfirmDialog'
import Spinner from '../components/Spinner'
import EmptyState from '../components/EmptyState'
import Pagination from '../components/Pagination'
import Alert from '../components/Alert'
import DossiersIncomplets from '../components/DossiersIncomplets'
import { useToast } from '../components/Toast'
import { Field, Input, Select } from '../components/Field'
import { downloadTablePdf } from '../utils/pdf'
import { formatDate } from '../utils/format'
import { exempleTelephone } from '../utils/pays'
import { aLeRole } from '../utils/roles'

const EMPTY_FORM = {
  matricule: '',
  nom: '',
  prenom: '',
  date_naissance: '',
  genre: '',
  email: '',
  telephone: '',
  adresse: '',
  classe_id: '',
  annee_scolaire: '2025-2026',
}

export default function Etudiants() {
  const toast = useToast()
  const navigate = useNavigate()
  const { user } = useAuth()
  const canViewSuivi = aLeRole(user?.role, ['admin', 'proviseur', 'censeur', 'cpe'])
  // Même règle que le serveur (EtudiantPolicy::update) : la modification des élèves est réservée à ces rôles.
  const canEditEleve = aLeRole(user?.role, ['admin', 'censeur', 'proviseur'])
  // Même règle que le serveur (EtudiantController : store/update) : création réservée à ces rôles.
  const canCreateEleve = aLeRole(user?.role, ['admin', 'censeur', 'proviseur', 'secretaire'])
  const { etablissement } = useEtablissement()
  // Compte parent : agents d'inscription uniquement.
  const gereParents = aLeRole(user?.role, ['admin', 'proviseur', 'secretaire'])
  const [parent, setParent] = useState(PARENT_VIDE)
  const [identifiants, setIdentifiants] = useState(null)
  const [eleveParent, setEleveParent] = useState(null)
  const [parentsLies, setParentsLies] = useState([])
  const [erreursParent, setErreursParent] = useState({})
  const [envoiParent, setEnvoiParent] = useState(false)
  const [items, setItems] = useState([])
  const [meta, setMeta] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState(null)

  const [search, setSearch] = useState('')
  const [filters, setFilters] = useState({ classe_id: '', genre: '', statut: '' })
  const [page, setPage] = useState(1)
  const [view, setView] = useState('table')

  const [classes, setClasses] = useState([])
  const [grouped, setGrouped] = useState({})

  const [modalOpen, setModalOpen] = useState(false)
  const [editing, setEditing] = useState(null)
  const [form, setForm] = useState(EMPTY_FORM)
  const [formErrors, setFormErrors] = useState({})
  const [doublons, setDoublons] = useState([])
  const [saving, setSaving] = useState(false)

  const [deleting, setDeleting] = useState(null)
  const [deleteLoading, setDeleteLoading] = useState(false)

  useEffect(() => {
    classesApi.list({ per_page: 1000 }).then((res) => setClasses(res.data.data)).catch(() => {})
  }, [])

  const fetchData = useCallback(async () => {
    setLoading(true)
    setError(null)
    try {
      const res = await etudiantsApi.list({
        search: search || undefined,
        classe_id: filters.classe_id || undefined,
        genre: filters.genre || undefined,
        statut: filters.statut || undefined,
        page,
      })
      setItems(res.data.data)
      setMeta(res.data)
    } catch (err) {
      setError(err.message)
    } finally {
      setLoading(false)
    }
  }, [search, filters, page])

  const fetchGrouped = useCallback(async () => {
    setLoading(true)
    setError(null)
    try {
      const res = await etudiantsApi.list({
        search: search || undefined,
        classe_id: filters.classe_id || undefined,
        genre: filters.genre || undefined,
        statut: filters.statut || undefined,
        per_page: 1000,
      })
      const byClasse = {}
      res.data.data.forEach((e) => {
        const key = e.classe ? `${e.classe.nom} (${e.classe.niveau})` : 'Sans classe'
        if (!byClasse[key]) byClasse[key] = []
        byClasse[key].push(e)
      })
      Object.keys(byClasse).forEach((k) => {
        byClasse[k].sort((a, b) => a.nom.localeCompare(b.nom) || a.prenom.localeCompare(b.prenom))
      })
      setGrouped(byClasse)
    } catch (err) {
      setError(err.message)
    } finally {
      setLoading(false)
    }
  }, [search, filters])

  useEffect(() => {
    const timer = setTimeout(() => (view === 'grouped' ? fetchGrouped() : fetchData()), 300)
    return () => clearTimeout(timer)
  }, [view, fetchGrouped, fetchData])

  const openCreate = () => {
    setEditing(null)
    setForm(etablissement?.annee_scolaire ? { ...EMPTY_FORM, annee_scolaire: etablissement.annee_scolaire } : EMPTY_FORM)
    setFormErrors({})
    setDoublons([])
    setParent(PARENT_VIDE)
    setModalOpen(true)
  }

  const openEdit = (item) => {
    setEditing(item)
    setForm({
      matricule: item.matricule || '',
      nom: item.nom,
      prenom: item.prenom,
      date_naissance: item.date_naissance || '',
      genre: item.genre || '',
      email: item.email || '',
      telephone: item.telephone || '',
      adresse: item.adresse || '',
      classe_id: item.classe_id || '',
      annee_scolaire: item.annee_scolaire || '2025-2026',
    })
    setFormErrors({})
    setDoublons([])
    setModalOpen(true)
  }

  const handleChange = (e) => {
    const { name, value } = e.target
    setForm((prev) => ({ ...prev, [name]: value, confirmer_doublon: false }))
    setFormErrors((prev) => ({ ...prev, [name]: undefined }))
    setDoublons([])
  }

  const handleFilterChange = (e) => {
    const { name, value } = e.target
    setFilters((prev) => ({ ...prev, [name]: value }))
    setPage(1)
  }

  const handleSubmit = async (e) => {
    e.preventDefault()
    setSaving(true)
    setFormErrors({})
    const payload = { ...form }
    if (editing) delete payload.confirmer_doublon
    if (!payload.date_naissance) payload.date_naissance = null
    if (!payload.classe_id) payload.classe_id = null

    try {
      if (editing) {
        await etudiantsApi.update(editing.id, payload)
        toast.success('Élève mis à jour avec succès.')
      } else {
        const res = await etudiantsApi.create({ ...payload, parent: gereParents ? parentAEnvoyer(parent) : undefined })
        toast.success('Élève créé avec succès.')
        if (res.data.compte_parent) setIdentifiants({ ...res.data.compte_parent, eleve: `${form.prenom} ${form.nom}` })
      }
      setModalOpen(false)
      view === 'grouped' ? fetchGrouped() : fetchData()
    } catch (err) {
      if (err.response?.data?.code === 'doublon_potentiel') {
        setDoublons(err.response.data.doublons || [])
      } else {
        if (err.errors) setFormErrors(err.errors); else toast.error(err.message)
      }
    } finally {
      setSaving(false)
    }
  }

  const ouvrirCompteParent = (item) => {
    setEleveParent(item)
    setParent(PARENT_VIDE)
    setErreursParent({})
    setParentsLies([])
    etudiantsApi.parents(item.id).then((r) => setParentsLies(r.data)).catch(() => {})
  }

  const enregistrerCompteParent = async (e) => {
    e.preventDefault()
    setEnvoiParent(true)
    setErreursParent({})
    try {
      const res = await etudiantsApi.compteParent(eleveParent.id, parent)
      setIdentifiants({ ...res.data.compte_parent, eleve: `${eleveParent.prenom} ${eleveParent.nom}` })
      setEleveParent(null)
    } catch (err) {
      setErreursParent(err.errors || {})
      if (!err.errors) toast.error(err.message)
    } finally {
      setEnvoiParent(false)
    }
  }

  const confirmDelete = async () => {
    setDeleteLoading(true)
    try {
      await etudiantsApi.remove(deleting.id)
      toast.success('Élève supprimé avec succès.')
      setDeleting(null)
      view === 'grouped' ? fetchGrouped() : fetchData()
    } catch (err) {
      toast.error(err.message)
    } finally {
      setDeleteLoading(false)
    }
  }

  const genreLabel = (genre) => (genre === 'M' ? 'Masculin' : genre === 'F' ? 'Féminin' : '—')

  // Export CSV généré par le serveur : mêmes colonnes et mêmes filtres que la liste affichée.
  const handleDownload = async () => {
    try {
      const res = await exportApi.elevesCsv({
        search: search || undefined,
        classe_id: filters.classe_id || undefined,
        genre: filters.genre || undefined,
        statut: filters.statut || undefined,
      })
      telecharger(res.data, `eleves-${new Date().toISOString().slice(0, 10)}.csv`)
    } catch (err) {
      toast.error(err.message || 'L’export des élèves n’a pas pu être téléchargé.')
    }
  }

  const handleDownloadPdf = () => {
    const columns = ['Nom', 'Prénom', 'Matricule', 'Classe', 'Genre']
    const rows = []
    const push = (e) =>
      rows.push([
        e.nom,
        e.prenom,
        e.matricule || '',
        e.classe?.nom || 'Sans classe',
        genreLabel(e.genre),
      ])

    if (view === 'grouped') {
      Object.values(grouped).forEach((list) => list.forEach(push))
    } else {
      items.forEach(push)
    }

    downloadTablePdf({
      title: 'Liste des élèves',
      subtitle: `Généré le ${new Date().toLocaleDateString('fr-FR')}`,
      columns,
      rows,
      filename: `eleves-${new Date().toISOString().slice(0, 10)}.pdf`,
    })
  }

  const total = Object.values(grouped).reduce((acc, list) => acc + list.length, 0)

  return (
    <div>
      <PageHeader
        title="Élèves"
        subtitle="Gérez et consultez les élèves par classe."
        search={search}
        onSearch={setSearch}
        searchPlaceholder="Rechercher un élève…"
        actionLabel={canCreateEleve ? 'Nouvel élève' : undefined}
        onAction={openCreate}
        extra={
          <>
            <Select
              name="classe_id"
              value={filters.classe_id}
              onChange={handleFilterChange}
              className="filter-select"
              aria-label="Filtrer par classe"
            >
              <option value="">Toutes les classes</option>
              {classes.map((classe) => (
                <option key={classe.id} value={classe.id}>
                  {classe.nom}
                </option>
              ))}
            </Select>
            <Select
              name="genre"
              value={filters.genre}
              onChange={handleFilterChange}
              className="filter-select"
              aria-label="Filtrer par genre"
            >
              <option value="">Tous les genres</option>
              <option value="M">Masculin</option>
              <option value="F">Féminin</option>
            </Select>
            <Select
              name="statut"
              value={filters.statut}
              onChange={handleFilterChange}
              className="filter-select"
              aria-label="Filtrer par statut"
            >
              <option value="">Tous les statuts</option>
              <option value="actif">Actifs (inscrits cette année)</option>
              <option value="inactif">Inactifs (non inscrits)</option>
            </Select>
            <div className="view-toggle no-print">
              <button
                type="button"
                className={`view-btn ${view === 'table' ? 'view-btn--active' : ''}`}
                onClick={() => setView('table')}
              >
                Tableau
              </button>
              <button
                type="button"
                className={`view-btn ${view === 'grouped' ? 'view-btn--active' : ''}`}
                onClick={() => setView('grouped')}
              >
                Par classe
              </button>
            </div>
            <button type="button" className="btn btn--ghost no-print" onClick={() => window.print()}>
              Imprimer
            </button>
            <button type="button" className="btn btn--ghost no-print" onClick={handleDownload}>
              Télécharger CSV
            </button>
            <button type="button" className="btn btn--ghost no-print" onClick={handleDownloadPdf}>
              Télécharger PDF
            </button>
          </>
        }
      />

      {aLeRole(user?.role, ['admin', 'proviseur', 'censeur', 'secretaire']) && <DossiersIncomplets />}

      {error && <Alert>{error}</Alert>}

      <div className="print-area">
        <div className="print-header">
          <h2>Liste des élèves</h2>
          <p>
            {filters.classe_id
              ? classes.find((c) => c.id == filters.classe_id)?.nom
              : 'Toutes les classes'}{' '}
            • {new Date().toLocaleDateString('fr-FR')}
          </p>
        </div>

        {loading ? (
          <div className="page-loader">
            <Spinner />
          </div>
        ) : view === 'grouped' ? (
          Object.keys(grouped).length === 0 ? (
            <EmptyState title="Aucun élève" description="Aucun élève ne correspond à vos critères." />
          ) : (
            <div className="class-sections">
              {Object.entries(grouped).map(([classeNom, eleves]) => (
                <section key={classeNom} className="class-section">
                  <h3 className="class-section-title">
                    {classeNom} <span className="class-section-count">({eleves.length})</span>
                  </h3>
                  <div className="table-wrapper">
                    <table className="table">
                      <thead>
                        <tr>
                          <th>N°</th>
                          <th>Nom</th>
                          <th>Prénom</th>
                          <th>Matricule</th>
                          <th>Genre</th>
                          <th>Date de naissance</th>
                          <th>Contact</th>
                        </tr>
                      </thead>
                      <tbody>
                        {eleves.map((item, idx) => (
                          <tr key={item.id}>
                            <td className="cell-muted">{idx + 1}</td>
                            <td className="cell-strong">{item.nom}</td>
                            <td>{item.prenom}</td>
                            <td className="cell-muted">{item.matricule || '—'}</td>
                            <td>{genreLabel(item.genre)}</td>
                            <td>{formatDate(item.date_naissance)}</td>
                            <td className="cell-muted">{item.telephone || item.email || '—'}</td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                </section>
              ))}
              <p className="class-sections-total">
                Total : <strong>{total}</strong> élève{total > 1 ? 's' : ''}
              </p>
            </div>
          )
        ) : items.length === 0 ? (
          <EmptyState
            title="Aucun élève"
            description={
              search
                ? 'Aucun élève ne correspond à votre recherche.'
                : search || filters.classe_id || filters.genre || filters.statut
                  ? 'Aucun élève ne correspond à ces filtres.'
                  : 'Commencez par ajouter votre premier élève.'
            }
            action={
              search || filters.classe_id || filters.genre || filters.statut ? (
                <button
                  type="button"
                  className="btn btn--ghost"
                  onClick={() => { setSearch(''); setFilters({ classe_id: '', genre: '', statut: '' }); setPage(1) }}
                >
                  Effacer la recherche et les filtres
                </button>
              ) : canCreateEleve ? (
                <button type="button" className="btn btn--primary" onClick={openCreate}>
                  + Nouvel élève
                </button>
              ) : null
            }
          />
        ) : (
          <div className="table-wrapper">
            <table className="table">
              <thead>
                <tr>
                  <th>Nom complet</th>
                  <th>Matricule</th>
                  <th>Classe</th>
                  <th>Genre</th>
                  <th>Date de naissance</th>
                  <th>Email</th>
                  <th className="th-actions no-print">Actions</th>
                </tr>
              </thead>
              <tbody>
                {items.map((item) => (
                  <tr key={item.id}>
                    <td className="cell-strong">
                      {item.prenom} {item.nom}
                    </td>
                    <td className="cell-muted">{item.matricule || '—'}</td>
                    <td>
                      {item.classe ? <span className="badge">{item.classe.nom}</span> : '—'}
                    </td>
                    <td>
                      {item.genre ? (
                        <span className={`badge ${item.genre === 'M' ? 'badge--blue' : 'badge--pink'}`}>
                          {genreLabel(item.genre)}
                        </span>
                      ) : (
                        '—'
                      )}
                    </td>
                    <td>{formatDate(item.date_naissance)}</td>
                    <td className="cell-muted">{item.email || '—'}</td>
                    <td className="cell-actions no-print">
                      {canViewSuivi && (
                        <button
                          type="button"
                          className="btn btn--ghost btn--sm"
                          onClick={() => navigate(`/etudiants/${item.id}/suivi`)}
                        >
                          Suivi
                        </button>
                      )}
                      {gereParents && (
                        <button type="button" className="btn btn--ghost btn--sm" onClick={() => ouvrirCompteParent(item)}>Parent</button>
                      )}
                      {canEditEleve && <button type="button" className="btn btn--ghost btn--sm" onClick={() => openEdit(item)}>Modifier</button>}
                      <button
                        type="button"
                        className="btn btn--ghost btn--sm"
                        disabled={Boolean(item.a_notes_validees || item.a_paiements)}
                        title={item.a_notes_validees || item.a_paiements ? 'Notes validées ou paiements : le dossier est conservé.' : 'Supprimer cet élève'}
                        onClick={() => setDeleting(item)}
                      >Supprimer</button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>

      {view === 'table' && meta && <Pagination meta={meta} onPageChange={setPage} />}

      <Modal
        open={modalOpen}
        title={editing ? "Modifier l'élève" : 'Nouvel élève'}
        onClose={() => setModalOpen(false)}
        size="lg"
        footer={
          <>
            <button type="button" className="btn btn--ghost" onClick={() => setModalOpen(false)} disabled={saving}>
              Annuler
            </button>
            <button type="submit" form="etudiant-form" className="btn btn--primary" disabled={saving}>
              {saving ? <><Spinner size="sm" /> Enregistrement…</> : editing ? 'Enregistrer' : 'Créer'}
            </button>
          </>
        }
      >
        <form id="etudiant-form" onSubmit={handleSubmit} noValidate>
          {doublons.length > 0 && (
            <Alert type="error">
              <strong>Vérifiez les doublons potentiels avant de continuer :</strong>
              <ul>
                {doublons.map((doublon) => (
                  <li key={doublon.id}>
                    {doublon.prenom} {doublon.nom} — {doublon.matricule || 'sans matricule'}
                    {doublon.date_naissance ? ` — né(e) le ${formatDate(doublon.date_naissance)}` : ''}
                    {doublon.classe ? ` — ${doublon.classe}` : ''}
                  </li>
                ))}
              </ul>
              <label className="field-checkbox">
                <input
                  type="checkbox"
                  checked={Boolean(form.confirmer_doublon)}
                  onChange={(e) => setForm((prev) => ({ ...prev, confirmer_doublon: e.target.checked }))}
                />
                <span>J’ai vérifié : il s’agit d’un autre élève, je confirme la création.</span>
              </label>
            </Alert>
          )}
          <h3 className="form-titre-section">Identité</h3>
          <div className="form-grid">
            <Field label="Prénom" htmlFor="prenom" required error={formErrors.prenom?.[0]}>
              <Input id="prenom" name="prenom" value={form.prenom} onChange={handleChange} placeholder="Ex : Moussa" error={formErrors.prenom?.[0]} />
            </Field>
            <Field label="Nom" htmlFor="nom" required error={formErrors.nom?.[0]}>
              <Input id="nom" name="nom" value={form.nom} onChange={handleChange} placeholder="Ex : Ndiaye" error={formErrors.nom?.[0]} />
            </Field>
          </div>
          <h3 className="form-titre-section">Scolarité</h3>
          <div className="form-grid">
            <Field label="Date de naissance" htmlFor="date_naissance" error={formErrors.date_naissance?.[0]}>
              <Input id="date_naissance" type="date" name="date_naissance" value={form.date_naissance} onChange={handleChange} error={formErrors.date_naissance?.[0]} />
            </Field>
            <Field label="Genre" htmlFor="genre" error={formErrors.genre?.[0]}>
              <Select id="genre" name="genre" value={form.genre} onChange={handleChange}>
                <option value="">— Sélectionner —</option>
                <option value="M">Masculin</option>
                <option value="F">Féminin</option>
              </Select>
            </Field>
          </div>
          <Field label="Classe" htmlFor="classe_id" error={formErrors.classe_id?.[0]}>
            <Select id="classe_id" name="classe_id" value={form.classe_id} onChange={handleChange}>
              <option value="">— Sans classe —</option>
              {classes.map((classe) => (
                <option key={classe.id} value={classe.id}>
                  {classe.nom} ({classe.niveau})
                </option>
              ))}
            </Select>
          </Field>
          <h3 className="form-titre-section">Contact</h3>
          <div className="form-grid">
            <Field label="Adresse e-mail" htmlFor="email" error={formErrors.email?.[0]} hint="Optionnel">
              <Input id="email" type="email" name="email" value={form.email} onChange={handleChange} placeholder="etudiant@ecole.com" error={formErrors.email?.[0]} />
            </Field>
            <Field label="Téléphone" htmlFor="telephone" error={formErrors.telephone?.[0]} hint="Optionnel">
              <Input id="telephone" name="telephone" value={form.telephone} onChange={handleChange} placeholder={exempleTelephone()} error={formErrors.telephone?.[0]} />
            </Field>
          </div>
          <Field label="Adresse" htmlFor="adresse" error={formErrors.adresse?.[0]} hint="Optionnel">
            <Input id="adresse" name="adresse" value={form.adresse} onChange={handleChange} placeholder="Ex : quartier, ville" error={formErrors.adresse?.[0]} />
          </Field>
          {!editing && gereParents && (
            <ChampsParent
              valeur={parent}
              onChange={setParent}
              erreurs={formErrors}
            />
          )}
        </form>
      </Modal>

      <Modal
        open={Boolean(eleveParent)}
        title={eleveParent ? `Compte parent — ${eleveParent.prenom} ${eleveParent.nom}` : ''}
        onClose={() => setEleveParent(null)}
        footer={
          <>
            <button type="button" className="btn btn--ghost" onClick={() => setEleveParent(null)} disabled={envoiParent}>Fermer</button>
            <button type="submit" form="compte-parent-form" className="btn btn--primary" disabled={envoiParent || !parent.nom.trim()}>
              {envoiParent ? 'Enregistrement…' : 'Créer ou relier'}
            </button>
          </>
        }
      >
        <form id="compte-parent-form" onSubmit={enregistrerCompteParent} noValidate>
          <ChampsParent valeur={parent} onChange={setParent} erreurs={erreursParent} parentsLies={parentsLies} />
        </form>
      </Modal>

      <IdentifiantsParent resultat={identifiants} eleve={identifiants?.eleve} onClose={() => setIdentifiants(null)} />

      <ConfirmDialog
        open={Boolean(deleting)}
        title="Supprimer l'élève"
        message={deleting ? `Voulez-vous vraiment supprimer l'élève « ${deleting.prenom} ${deleting.nom} » ?` : ''}
        loading={deleteLoading}
        onConfirm={confirmDelete}
        onCancel={() => setDeleting(null)}
      />
    </div>
  )
}
