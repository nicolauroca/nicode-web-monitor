# Working agreement

Read `docs/README.md` and `docs/development-context.txt` before making changes.
The maintained corporate standard is `docs/nicode-studio/NICODE-STUDIO-NORMA.md`;
its portable kit has a separate version from this application's development releases.

- Keep `docs` current in the same change as the implementation. Replace obsolete
  instructions; historical evidence belongs in Git history, not active guides.
- This is pre-beta development. Backward compatibility with earlier development
  releases is not a requirement. Do not add migration layers for that purpose.
- A Joomla can be central, monitored, or both. Keep the two component identities
  and the two package owners independent. Exercise self-monitoring in tests.
- End users install the `pkg_` archives and connect from the component UI; UUIDs,
  inventory hashes, IP selection and task parameters are implementation details.
- Administrator components use the full available width and the shared compact
  Nicode Studio bar. Follow `docs/brand/administrator-shell.md`; keep its canonical
  sources in `tools/brand` and install independent copies in each component.
- Keep product identity at the left (its own icon, name and section) and the
  Nicode Studio signature at the right. The studio logo never substitutes for
  a product icon; follow the shared bar contract for narrow screens.
- Use Joomla's native administrator toolbar for primary navigation and global
  actions. Keep the brand strip for identity/help and deeper navigation inside
  the component; do not duplicate the primary menu in the component body.
- Follow `docs/brand/administrator-ux.md`: one main task per page, progressive
  detail, explicit parent/back links, preserved list context and clear outcomes.
  Do not pile independent workflows into a long dashboard or accordion page.
- Preserve HTTPS verification, validated/pinned public destinations, separate
  maintenance permissions and credentials, explicit maintenance confirmation,
  and reconciliation of uncertain effects.
- Only disposable installations may be used for write fixtures. Never put
  credentials, inventories, database dumps or generated environments into Git.
