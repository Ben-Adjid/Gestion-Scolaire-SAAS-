import { useCallback, useEffect, useState } from 'react'
import { classesApi, etudiantsApi, exportApi, fraisScolairesApi, telecharger } from '../api/endpoints'
import RecuApercu from '../components/RecuApercu'
import RapprochementFrais from '../components/RapprochementFrais'
import { formatDate } from '../utils/format'
import PageHeader from '../components/PageHeader'
import Modal from '../components/Modal'
import ConfirmDialog from '../components/ConfirmDialog'
import Spinner from '../components/Spinner'
import EmptyState from '../components/EmptyState'
import Pagination from '../components/Pagination'
import Alert from '../components/Alert'
import { useToast } from '../components/Toast'
import { useAuth } from '../context/AuthContext'
import { useEtablissement } from '../context/EtablissementContext'
import { Field, Input, Select } from '../components/Field'
import { formatMontant, monnaie } from '../utils/pays'
import { aLeRole } from '../utils/roles'

const MODES = [
  { value: 'especes', label: 'Espèces' },
  { value: 'cheque', label: 'Chèque' },
]

function money(v) {
  return new Intl.NumberFormat('fr-FR').format(Number(v || 0))
}

function statutBadge(frais) {
  if (frais.montant_paye >= frais.montant_total && frais.montant_total > 0) {
    return { label: 'Payé', cls: 'badge--success' }
  }
  if (frais.montant_paye > 0) {
    return { label: 'Partiel', cls: 'badge--amber' }
  }
  return { label: 'Impayé', cls: 'badge--danger' }
}

export default function FraisScolaires() {
  const toast = useToast()
  const { user } = useAuth()
  const { etablissement } = useEtablissement()
  const canEdit = aLeRole(user?.role, ['admin', 'gestionnaire', 'agent_comptable'])
  // Année choisie par l'utilisateur ; à défaut, l'année en cours de l'école (connue après le chargement de l'école).
  const [anneeChoisie, setAnneeChoisie] = useState(null)
  const anneeAffichee = anneeChoisie ?? etablissement.annee_scolaire ?? ''
  const setAnneeAffichee = setAnneeChoisie

  const [items, setItems] = useState([])
  const [meta, setMeta] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState(null)
  const [stats, setStats] = useState(null)

  const [search, setSearch] = useState('')
  const [classeId, setClasseId] = useState('')
  const [statut, setStatut] = useState('')
  const [page, setPage] = useState(1)

  const [classes, setClasses] = useState([])
  const [etudiants, setEtudiants] = useState([])

  const [modalOpen, setModalOpen] = useState(false)
  const [editing, setEditing] = useState(null)
  const [form, setForm] = useState({ etudiant_id: '', annee_scolaire: anneeAffichee, montant_total: '' })
  const [formErrors, setFormErrors] = useState({})
  const [saving, setSaving] = useState(false)

  const [paiementFor, setPaiementFor] = useState(null)
  // Formulaire d'encaissement vide : mode par défaut « espèces », date du jour.
  const formulairePaiementVide = () => ({
    montant: '',
    date_paiement: new Date().toISOString().slice(0, 10),
    mode: 'especes',
    payeur_nom: '',
  })
  const [paiementForm, setPaiementForm] = useState(formulairePaiementVide)
  const [savingPaiement, setSavingPaiement] = useState(false)
  const [recusDe, setRecusDe] = useState(null)
  const [paiementsRecus, setPaiementsRecus] = useState([])

  const exporterCsv = async () => {
    try {
      const res = await exportApi.fraisCsv(anneeAffichee)
      telecharger(res.data, `frais-scolaires-${anneeAffichee}.xlsx`)
    } catch (err) {
      toast.error(err.message)
    }
  }

  const ouvrirRecus = async (item) => {
    setRecusDe(item)
    try {
      const res = await fraisScolairesApi.paiements(item.id)
      setPaiementsRecus(res.data)
    } catch (err) {
      toast.error(err.message)
    }
  }

  // Reçu au format PDF, généré aux couleurs de l'école (plus de fichier HTML).
  // Ouvre l'aperçu du reçu : téléchargement PDF et impression depuis la fenêtre.
  const voirRecu = (paiement) => {
    if (!recusDe) return
    setApercuRecu({
      paiement,
      frais: recusDe,
      eleve: {
        prenom: recusDe.etudiant?.prenom,
        nom: recusDe.etudiant?.nom,
        matricule: recusDe.etudiant?.matricule,
        classe: recusDe.etudiant?.classe?.nom,
        niveau: recusDe.etudiant?.classe?.niveau,
      },
      etablissement: { ...etablissement, monnaie: etablissement?.pays_info?.monnaie },
    })
  }
  const [apercuRecu, setApercuRecu] = useState(null)

  const [deleting, setDeleting] = useState(null)
  const [deleteLoading, setDeleteLoading] = useState(false)

  const [bulkOpen, setBulkOpen] = useState(false)
  const [bulkForm, setBulkForm] = useState({ classe_id: '', montant_total: '' })
  const [savingBulk, setSavingBulk] = useState(false)

  useEffect(() => {
    classesApi.list({ per_page: 1000 }).then((res) => setClasses(res.data.data)).catch(() => {})
    etudiantsApi.list({ per_page: 1000 }).then((res) => setEtudiants(res.data.data)).catch(() => {})
  }, [])

  const fetchData = useCallback(async () => {
    setLoading(true)
    setError(null)
    try {
      const res = await fraisScolairesApi.list({
        search: search || undefined,
        classe_id: classeId || undefined,
        statut: statut || undefined,
        annee_scolaire: anneeAffichee,
        page,
      })
      setItems(res.data.data)
      setMeta(res.data)
    } catch (err) {
      setError(err.message)
    } finally {
      setLoading(false)
    }
  }, [search, classeId, statut, anneeAffichee, page])

  useEffect(() => {
    const timer = setTimeout(fetchData, 300)
    return () => clearTimeout(timer)
  }, [fetchData])

  useEffect(() => {
    fraisScolairesApi.stats({ annee_scolaire: anneeAffichee }).then((res) => setStats(res.data)).catch(() => {})
  }, [items, anneeAffichee])

  const openCreate = () => {
    setEditing(null)
    setForm({ etudiant_id: '', annee_scolaire: anneeAffichee, montant_total: '' })
    setFormErrors({})
    setModalOpen(true)
  }

  const openEdit = (item) => {
    setEditing(item)
    setForm({
      etudiant_id: item.etudiant_id,
      annee_scolaire: item.annee_scolaire,
      montant_total: item.montant_total,
    })
    setFormErrors({})
    setModalOpen(true)
  }

  const handleChange = (e) => {
    const { name, value } = e.target
    setForm((prev) => ({ ...prev, [name]: value }))
    setFormErrors((prev) => ({ ...prev, [name]: undefined }))
  }

  const handleSubmit = async (e) => {
    e.preventDefault()
    setSaving(true)
    setFormErrors({})
    try {
      if (editing) {
        await fraisScolairesApi.update(editing.id, { ...form, etudiant_id: editing.etudiant_id })
        toast.success('Frais mis à jour avec succès.')
      } else {
        await fraisScolairesApi.create(form)
        toast.success('Frais scolaires enregistrés.')
        setAnneeAffichee(form.annee_scolaire)
      }
      setModalOpen(false)
      fetchData()
    } catch (err) {
      if (err.errors) setFormErrors(err.errors); else toast.error(err.message)
    } finally {
      setSaving(false)
    }
  }

  const openPaiement = (item) => {
    setPaiementFor(item)
    setPaiementForm({ ...formulairePaiementVide(), montant: item.reste > 0 ? item.reste : '' })
  }

  const handlePaiementSubmit = async (e) => {
    e.preventDefault()
    setSavingPaiement(true)
    try {
      await fraisScolairesApi.addPaiement(paiementFor.id, paiementForm)
      toast.success('Paiement enregistré avec succès.')
      // Formulaire entièrement réinitialisé : montant, payeur, date et mode repartent de zéro.
      setPaiementForm(formulairePaiementVide())
      setPaiementFor(null)
      fetchData()
    } catch (err) {
      toast.error(err.message)
    } finally {
      setSavingPaiement(false)
    }
  }

  const relancerIndividuellement = async (frais) => {
    try {
      const res = await fraisScolairesApi.relancer(frais.id)
      toast.success(res.data.message)
    } catch (err) {
      toast.error(err.message)
    }
  }

  const confirmDelete = async () => {
    setDeleteLoading(true)
    try {
      await fraisScolairesApi.remove(deleting.id)
      toast.success('Frais supprimés.')
      setDeleting(null)
      fetchData()
    } catch (err) {
      toast.error(err.message)
    } finally {
      setDeleteLoading(false)
    }
  }

  const handleBulkSubmit = async (e) => {
    e.preventDefault()
    setSavingBulk(true)
    try {
      const res = await fraisScolairesApi.bulkInit({ ...bulkForm, annee_scolaire: anneeAffichee })
      toast.success(res.data.message)
      setBulkOpen(false)
      fetchData()
    } catch (err) {
      toast.error(err.message)
    } finally {
      setSavingBulk(false)
    }
  }

  return (
    <div>
      <PageHeader
        title="Frais scolaires"
        subtitle="Suivi des frais de scolarité, des paiements et des restes à payer."
        search={search}
        onSearch={setSearch}
        searchPlaceholder="Rechercher un élève…"
        actionLabel={canEdit ? 'Ajouter des frais' : null}
        onAction={canEdit ? openCreate : undefined}
        extra={
          <>
            <button type="button" className="btn btn--ghost" onClick={exporterCsv}>
              Exporter Excel
            </button>
            {canEdit && (
              <button type="button" className="btn btn--ghost" onClick={() => setBulkOpen(true)}>
                Initialiser une classe
              </button>
            )}
            <Select
              value={classeId}
              onChange={(e) => { setClasseId(e.target.value); setPage(1) }}
              className="filter-select"
              aria-label="Filtrer par classe"
            >
              <option value="">Toutes les classes</option>
              {classes.map((c) => (
                <option key={c.id} value={c.id}>{c.nom}</option>
              ))}
            </Select>
            <Input
              value={anneeAffichee}
              onChange={(e) => { setAnneeAffichee(e.target.value.trim()); setPage(1) }}
              placeholder="Année (ex. 2026-2027)"
              aria-label="Année scolaire"
              className="filter-select"
            />
            <Select
              value={statut}
              onChange={(e) => { setStatut(e.target.value); setPage(1) }}
              className="filter-select"
              aria-label="Filtrer par statut"
            >
              <option value="">Tous les statuts</option>
              <option value="paye">Payé</option>
              <option value="partiel">Partiel</option>
              <option value="impaye">Impayé</option>
            </Select>
          </>
        }
      />

      {aLeRole(user?.role, ['admin', 'proviseur', 'gestionnaire', 'agent_comptable']) && (
        <RapprochementFrais peutRelancer={aLeRole(user?.role, ['admin'])} annee={anneeAffichee} />
      )}

      {stats && (
        <div className="stat-grid stat-grid--4">
          <div className="stat-card stat-card--indigo">
            <div className="stat-body">
              <span className="stat-value">{money(stats.montant_total)}</span>
              <span className="stat-label">Montant attendu</span>
            </div>
          </div>
          <div className="stat-card stat-card--green">
            <div className="stat-body">
              <span className="stat-value">{money(stats.montant_paye)}</span>
              <span className="stat-label">Encaissé</span>
            </div>
          </div>
          <div className="stat-card stat-card--rose">
            <div className="stat-body">
              <span className="stat-value">{money(stats.reste)}</span>
              <span className="stat-label">Reste à payer</span>
            </div>
          </div>
          <div className="stat-card stat-card--amber">
            <div className="stat-body">
              <span className="stat-value">{stats.effectif}</span>
              <span className="stat-label">Élèves suivis</span>
            </div>
          </div>
        </div>
      )}

      {error && <Alert>{error}</Alert>}

      <div className="card">
        <div className="card-body">
          {loading ? (
            <div className="page-loader"><Spinner /></div>
          ) : items.length === 0 ? (
            <EmptyState
              title="Aucun frais enregistré"
              description="Ajoutez les frais de scolarité de vos élèves pour suivre les paiements."
            />
          ) : (
            <div className="table-wrapper">
              <table className="table">
                <thead>
                  <tr>
                    <th>Élève</th>
                    <th>Classe</th>
                    <th>Montant total</th>
                    <th>Payé</th>
                    <th>Reste</th>
                    <th>Statut</th>
                    <th className="th-actions">Actions</th>
                  </tr>
                </thead>
                <tbody>
                  {items.map((item) => {
                    const s = statutBadge(item)
                    return (
                      <tr key={item.id}>
                        <td className="cell-strong">
                          {item.etudiant?.prenom} {item.etudiant?.nom}
                          <div className="muted u-font-size-12">{item.etudiant?.matricule}</div>
                        </td>
                        <td><span className="badge">{item.etudiant?.classe?.nom || '—'}</span></td>
                        <td>{money(item.montant_total)}</td>
                        <td className="cell-strong">{money(item.montant_paye)}</td>
                        <td className={item.reste > 0 ? 'cell-danger' : ''}>{money(item.reste)}</td>
                        <td><span className={`badge ${s.cls}`}>{s.label}</span></td>
                        <td className="cell-actions">
                          <button type="button" className="btn btn--ghost btn--sm" onClick={() => ouvrirRecus(item)}>
                            Reçus
                          </button>
                          {canEdit && (
                            <>
                              {item.reste > 0 && (
                                <button type="button" className="btn btn--ghost btn--sm" onClick={() => relancerIndividuellement(item)}>
                                  Relancer
                                </button>
                              )}
                              {Number(item.reste) > 0 ? (
                                <button type="button" className="btn btn--ghost btn--sm" onClick={() => openPaiement(item)}>
                                  Encaisser
                                </button>
                              ) : (
                                <span className="badge badge--success">Soldé</span>
                              )}
                              <button type="button" className="btn btn--ghost btn--sm" onClick={() => openEdit(item)}>Modifier</button>
                              <button
                                type="button"
                                className="btn btn--ghost btn--sm"
                                disabled={Number(item.montant_paye) > 0}
                                title={Number(item.montant_paye) > 0 ? 'Des paiements sont encaissés : la suppression n’est plus possible.' : 'Supprimer ces frais'}
                                onClick={() => setDeleting(item)}
                              >
                                Supprimer
                              </button>
                            </>
                          )}
                        </td>
                      </tr>
                    )
                  })}
                </tbody>
              </table>
            </div>
          )}
        </div>
        {meta && <Pagination meta={meta} onPageChange={setPage} />}
      </div>

      <Modal
        open={Boolean(recusDe)}
        title={recusDe ? `Reçus — ${recusDe.etudiant?.prenom ?? ''} ${recusDe.etudiant?.nom ?? ''}` : ''}
        onClose={() => setRecusDe(null)}
        footer={<button type="button" className="btn btn--ghost" onClick={() => setRecusDe(null)}>Fermer</button>}
      >
        {paiementsRecus.length === 0 ? (
          <p className="muted">Aucun paiement enregistré pour ces frais.</p>
        ) : (
          <ul className="top-list">
            {paiementsRecus.map((p) => (
              <li key={p.id} className="top-item">
                <span className="top-name">{formatDate(p.date_paiement)} — {formatMontant(p.montant)} ({MODES.find((m) => m.value === p.mode_paiement)?.label || p.mode_paiement})</span>
                <button type="button" className="btn btn--ghost btn--sm" onClick={() => voirRecu(p)}>Voir le reçu</button>
              </li>
            ))}
          </ul>
        )}
      </Modal>

      <Modal
        open={modalOpen}
        title={editing ? 'Modifier les frais' : 'Ajouter des frais'}
        onClose={() => setModalOpen(false)}
        footer={
          <>
            <button type="button" className="btn btn--ghost" onClick={() => setModalOpen(false)} disabled={saving}>Annuler</button>
            <button type="submit" form="frais-form" className="btn btn--primary" disabled={saving}>
              {saving ? <><Spinner size="sm" /> Enregistrement…</> : 'Enregistrer'}
            </button>
          </>
        }
      >
        <form id="frais-form" onSubmit={handleSubmit} noValidate>
          <h3 className="form-titre-section">Élève et frais</h3>
          {!editing && (
            <Field label="Élève" htmlFor="etudiant_id" required error={formErrors.etudiant_id?.[0]}>
              <Select id="etudiant_id" name="etudiant_id" value={form.etudiant_id} onChange={handleChange}>
                <option value="">— Sélectionner —</option>
                {etudiants.map((e) => (
                  <option key={e.id} value={e.id}>
                    {e.prenom} {e.nom} {e.matricule ? `(${e.matricule})` : ''}
                  </option>
                ))}
              </Select>
            </Field>
          )}
          <div className="form-grid">
            <Field label="Année scolaire" htmlFor="annee_scolaire" required error={formErrors.annee_scolaire?.[0]}>
              <Input id="annee_scolaire" name="annee_scolaire" value={form.annee_scolaire} onChange={handleChange} />
            </Field>
            <Field label={`Montant total (${monnaie()})`} htmlFor="montant_total" required error={formErrors.montant_total?.[0]}>
              <Input id="montant_total" type="number" min="0" step="0.01" name="montant_total" value={form.montant_total} onChange={handleChange} />
            </Field>
          </div>
        </form>
      </Modal>

      <Modal
        open={Boolean(paiementFor)}
        title={`Enregistrer un paiement — ${paiementFor?.etudiant?.prenom} ${paiementFor?.etudiant?.nom}`}
        onClose={() => setPaiementFor(null)}
        size="sm"
        footer={
          <>
            <button type="button" className="btn btn--ghost" onClick={() => setPaiementFor(null)} disabled={savingPaiement}>Annuler</button>
            <button type="submit" form="paiement-form" className="btn btn--primary" disabled={savingPaiement}>
              {savingPaiement ? <><Spinner size="sm" /> Encaissement…</> : 'Encaisser'}
            </button>
          </>
        }
      >
        <form id="paiement-form" onSubmit={handlePaiementSubmit} noValidate>
          <Field label={`Montant (${monnaie()})`} htmlFor="paiement-montant" required>
            <Input
              id="paiement-montant"
              type="number"
              min="0"
              step="0.01"
              name="montant"
              value={paiementForm.montant}
              onChange={(e) => setPaiementForm((prev) => ({ ...prev, montant: e.target.value }))}
            />
          </Field>
          <Field label="Payeur (facultatif)" htmlFor="paiement-payeur" hint="Laissez vide : le nom du tuteur de l’élève apparaît sur le reçu.">
            <Input
              id="paiement-payeur"
              name="payeur_nom"
              maxLength={120}
              value={paiementForm.payeur_nom}
              onChange={(e) => setPaiementForm((prev) => ({ ...prev, payeur_nom: e.target.value }))}
            />
          </Field>
          <div className="form-grid">
            <Field label="Date" htmlFor="paiement-date" required>
              <Input
                id="paiement-date"
                type="date"
                name="date_paiement"
                value={paiementForm.date_paiement}
                onChange={(e) => setPaiementForm((prev) => ({ ...prev, date_paiement: e.target.value }))}
              />
            </Field>
            <Field label="Mode" htmlFor="paiement-mode">
              <Select
                id="paiement-mode"
                name="mode"
                value={paiementForm.mode}
                onChange={(e) => setPaiementForm((prev) => ({ ...prev, mode: e.target.value }))}
              >
                {MODES.map((m) => (
                  <option key={m.value} value={m.value}>{m.label}</option>
                ))}
              </Select>
            </Field>
          </div>
        </form>
      </Modal>

      <Modal
        open={bulkOpen}
        title="Initialiser les frais d'une classe"
        onClose={() => setBulkOpen(false)}
        footer={
          <>
            <button type="button" className="btn btn--ghost" onClick={() => setBulkOpen(false)} disabled={savingBulk}>Annuler</button>
            <button type="submit" form="bulk-frais-form" className="btn btn--primary" disabled={savingBulk}>
              {savingBulk ? 'Initialisation…' : 'Initialiser'}
            </button>
          </>
        }
      >
        <form id="bulk-frais-form" onSubmit={handleBulkSubmit} noValidate>
          <p className="field-hint u-margin-bottom-14">
            Crée automatiquement les frais de {anneeAffichee} pour tous les élèves de la classe qui n'en ont pas encore.
          </p>
          <Field label="Classe" htmlFor="bulk-classe" required>
            <Select
              id="bulk-classe"
              name="classe_id"
              value={bulkForm.classe_id}
              onChange={(e) => setBulkForm((prev) => ({ ...prev, classe_id: e.target.value }))}
            >
              <option value="">— Sélectionner —</option>
              {classes.map((c) => (
                <option key={c.id} value={c.id}>{c.nom} ({c.niveau})</option>
              ))}
            </Select>
          </Field>
          <Field label={`Montant total (${monnaie()})`} htmlFor="bulk-montant" required>
            <Input
              id="bulk-montant"
              type="number"
              min="0"
              step="0.01"
              name="montant_total"
              value={bulkForm.montant_total}
              onChange={(e) => setBulkForm((prev) => ({ ...prev, montant_total: e.target.value }))}
            />
          </Field>
        </form>
      </Modal>

      <RecuApercu recu={apercuRecu} onClose={() => setApercuRecu(null)} />

      <ConfirmDialog
        open={Boolean(deleting)}
        title="Supprimer les frais"
        message="Voulez-vous vraiment supprimer ces frais scolaires ?"
        loading={deleteLoading}
        onConfirm={confirmDelete}
        onCancel={() => setDeleting(null)}
      />
    </div>
  )
}
