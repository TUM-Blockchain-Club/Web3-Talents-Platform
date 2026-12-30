# Dependency maintenance

Keep Next.js and eslint-config-next on the same patched release; React and React DOM share an exact version. Use pnpm and the committed pnpm-lock.yaml. The npm lockfile is superseded by this lockfile.

Install with `pnpm install --frozen-lockfile --ignore-scripts`, then run the available build, lint, typecheck and test scripts. Audit with `pnpm audit`. Verify builds with synthetic configuration; keep database, email and blockchain mutations out of dependency checks.

In `apps/web`, `tsc` runs TypeScript 7 from the `@typescript/native` alias. The `typescript` package name points to `@typescript/typescript6` because `typescript-eslint` still needs the TypeScript 6 API. Drop the alias once it supports TypeScript 7.

pnpm stops an install when a dependency has an unreviewed build script. Record the decision under `allowBuilds` in pnpm-workspace.yaml.

Security overrides in pnpm-workspace.yaml pin patched indirect dependencies where parent packages still select an affected version. Review overrides when upgrading their parents; do not replace incompatible major versions merely to clear an audit.

The TypeScript reference apps use pnpm workspaces. Moodle runtime and data are maintained separately.
