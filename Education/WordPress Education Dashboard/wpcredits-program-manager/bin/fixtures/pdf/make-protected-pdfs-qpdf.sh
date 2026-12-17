#!/usr/bin/env bash
# The protected PDFs bin/test-pdf-check.php reads for the revisions Apple's writers do not
# write (Scan release 2, IDB-01): AES-256 at revisions 6 and 5 (/V 5), RC4 with a 40-bit key at
# revision 2 (/V 1), and AES-128 at revision 4 with its metadata left unencrypted.
#
# Written by qpdf (Homebrew's formula `qpdf`; version 12.4.2 wrote the files kept here), so the
# encryption the scan checks is an implementation that is not the plugin's. Each file is
# plain.pdf, the one page with a drawn box and the invented title "Example agreement", with an
# owner password only (it opens with none) and with a user password too (one is needed to open
# it). Run from this folder:
#
#   bash make-protected-pdfs-qpdf.sh
#
# The passwords are invented and printed here on purpose, as in make-protected-pdfs.swift:
# "owner-example" and "user-example" protect nothing. qpdf picks fresh salts on every run, so
# another run writes other bytes with the same answers.
#
# Two files kept here are not written again by a run: owner-aes-256-stops-64.pdf and
# owner-aes-256-stops-67.pdf. They are the first command below, run 700 times, and picked for
# where revision 6's hash stops (ISO 32000-2, algorithm 2.B: from round 64 on, once the last
# byte of a round is no more than the round's number less 32). The first stops at round 64, the
# earliest it may, on a byte of exactly 32. The second stops at round 67 on a byte of exactly
# 35, a round after a byte one over that round's bound, with round 63 ending on a byte that
# would stop a later round. A hash that stops a byte early or late, or that looks a round early
# or late, reads one of the two wrong; a file picked by chance, as owner-aes-256.pdf was, reads
# right under all four. bin/test-pdf-check.php works the rounds out again from the files.
set -euo pipefail
cd "$(dirname "$0")"

owner=owner-example
user=user-example

# AES-256: the revision of PDF 2.0 (/R 6), and the one before it (/R 5).
qpdf --encrypt --user-password= --owner-password="$owner" --bits=256 --modify=none -- plain.pdf owner-aes-256.pdf
qpdf --encrypt --user-password="$user" --owner-password="$owner" --bits=256 --modify=none -- plain.pdf user-aes-256.pdf
qpdf --encrypt --user-password= --owner-password="$owner" --bits=256 --force-R5 --modify=none -- plain.pdf owner-aes-256-r5.pdf
qpdf --encrypt --user-password="$user" --owner-password="$owner" --bits=256 --force-R5 --modify=none -- plain.pdf user-aes-256-r5.pdf

# AES-256 with a user password and no owner password, which qpdf refuses to write until told it
# is insecure: the empty password is then the owner's, and qpdf itself opens the file with none.
# The scan tries the empty password as the user's alone and refuses the file as one that needs a
# password, as a reader that does the same would ask for one.
qpdf --encrypt --user-password="$user" --owner-password= --bits=256 --allow-insecure --modify=none -- plain.pdf user-aes-256-no-owner.pdf
qpdf --encrypt --user-password="$user" --owner-password= --bits=256 --allow-insecure --force-R5 --modify=none -- plain.pdf user-aes-256-r5-no-owner.pdf

# AES-128 at revision 4 with the metadata left unencrypted (/EncryptMetadata false), which puts
# four more bytes into the key: the one branch of revision 4 Apple's writers do not take.
qpdf --encrypt --user-password= --owner-password="$owner" --bits=128 --use-aes=y --modify=none --cleartext-metadata -- plain.pdf owner-aes-128-clear-metadata.pdf

# RC4 with a 40-bit key at revision 2, which qpdf writes only when told the cipher is weak.
qpdf --allow-weak-crypto --encrypt --user-password= --owner-password="$owner" --bits=40 --modify=n -- plain.pdf owner-rc4-40-r2.pdf
qpdf --allow-weak-crypto --encrypt --user-password="$user" --owner-password="$owner" --bits=40 --modify=n -- plain.pdf user-rc4-40-r2.pdf
