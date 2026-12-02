# Rapports par US

Un fichier par US : ce que demande le backlog, ce qui existe (avant), les divergences et leur correction,
ce que l'ossature (PR #5) a déjà réglé, et ce qui reste à faire. À lire après `CONTRIBUTING.md`.

| US | Responsable | Branche actuelle | Priorité |
| --- | --- | --- | --- |
| [US-01](US-01.md) Contrat OpenAPI | Laurel | `laurel/docs-architecture` | Haute |
| [US-02](US-02.md) Schéma de données | Stane | fusionnée (suite : `fix/us-02-schema-suite`) | Moyenne |
| [US-03](US-03.md) Connexion | Elziana | à créer | **Bloquante** |
| [US-04](US-04.md) Rôles et droits | Amos | `feature/us-04-roles-amos` → à refaire | **Bloquante** |
| [US-05](US-05.md) Interface MoMo | Uriel | `feature/us-05-interface-momo` | Haute |
| [US-06](US-06.md) Mailpit, SMS simulé | Gloria | `feature/us-06-sms-mailpit` | Moyenne |
| [US-07 / US-09](US-07.md) SPA et maquettes | Jean-Eudes, Fadine | `docs/maquettes` ; `feature/us-07-socle-spa` à créer | Haute |
| [US-10 / US-11](US-10.md) CI, Docker, démo | Duvalier | socle posé par la PR #5 | Haute |
| [US-12](US-12.md) Référentiels | Stane | `feature/us-12-referentiels` | Haute |
| [US-13](US-13.md) Élèves et parents | Elziana | à créer | **Bloquante** |
| [US-14](US-14.md) FeeGenerator | Amos | à créer | **Bloquante** |
| [US-16](US-16.md) Frais généraux facultatifs | Laurel | `feature/us-16-frais-generaux` | Moyenne |
| [US-17](US-17.md) Paiement MoMo | Uriel | `feature/us-17-paiement-momo` | **Bloquante (faille P1)** |
| [US-18](US-18.md) Webhook et simulateur | Gloria | à créer | **Bloquante** |
| [US-27](US-27.md) Journal d'audit | Laurel | `feature/us-27-journal-audit` | Moyenne |
| [US-28](US-28.md) Sandbox MoMo | Uriel | `feature/us-28-momo-sandbox` | **Bloquante (X1)** |
| [US-29](US-29.md) Notifications de paiement | Gloria | `feature/us-29-notifications-paiement` | Moyenne |
| [US-38](US-38.md) Rappels d'échéance | Uriel | `feature/us-38-rappels-echeances` | Moyenne |

## Ordre de fusion

1. PR #5 — ossature (socle).
2. US-04 (Spatie, rôles anglais) — puis US-02 suite (M1, M4).
3. US-01 (contrat), US-03, US-12.
4. US-06 → US-29 ; US-05 → US-17 → US-28 (P1 et X1 corrigés avant).
5. US-13, US-14, US-18, puis US-38.
6. US-07 en parallèle, sur les mocks issus du contrat.
