# Repository instructions

Follow the engineering, security, compatibility, design and release rules in [CLAUDE.md](CLAUDE.md).

Batch approved issues on separate branches and merge only after all applicable exact-revision CI is green. Routine develop merges do not publish Docker images. Request one explicit Dev publication at the end of the approved batch, using the current develop tip and the procedure in [docs/ci-cd.md](docs/ci-cd.md). Retain targeted PR candidate checks and all full exact-image publication gates; never publish stable, latest or beta without separate owner approval.
