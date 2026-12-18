#!/usr/bin/env bash
# Serialize rehearsal site deploys without GitHub's one-slot queue.
# GitHub cancels a pending run when a newer one arrives, even when
# cancel-in-progress is false. This lock lets every run stay in progress
# and wait. The stamp is this run's id, so release does not delete another
# run's lock.
#
# A stale stamp is claimed with FTP rename before it is deleted, and the
# renamed bytes are checked again. Rename fails for every runner except one,
# and a stamp that changed is renamed back, so a steal cannot drop a lock
# another run has just taken. A missing stamp is removed only when get says
# the file is absent. Transfer errors are not treated as an empty lock.
set -euo pipefail

action="${1:?usage: rehearsal-deploy-lock.sh acquire|release|defaults}"

# Production deploys use FTPS. Tests can set REHEARSAL_FTP_SSL=no.
ssl_force="${REHEARSAL_FTP_SSL:-yes}"
run_id="${GITHUB_RUN_ID:-local-$$}"
stale_seconds="${STALE_SECONDS:-1800}"
empty_steal_seconds="${EMPTY_STEAL_SECONDS:-120}"
poll_seconds="${LOCK_POLL_SECONDS:-15}"
# Wait past the stale threshold so a crashed run's stamp can be reclaimed
# before this run gives up.
if [[ -n "${WAIT_SECONDS:-}" ]]; then
	wait_seconds="${WAIT_SECONDS}"
else
	wait_seconds=$((stale_seconds + 300))
fi
if (( wait_seconds <= stale_seconds )); then
	wait_seconds=$((stale_seconds + poll_seconds))
fi
stamp_local="${REHEARSAL_LOCK_STAMP:-/tmp/rehearsal-deploy-lock-stamp}"
stamp_remote="${REHEARSAL_LOCK_REMOTE:-/tmp/rehearsal-deploy-lock-remote}"
lftp_log="${REHEARSAL_LFTP_LOG:-/tmp/rehearsal-lftp-last.log}"
claim_name=".deploy-lock/stamp.claim.${run_id}"

if [[ "$action" == "defaults" ]]; then
	printf '%s %s\n' "$wait_seconds" "$stale_seconds"
	exit 0
fi

: "${FTP_SERVER:?}" "${FTP_USER:?}" "${FTP_PASS:?}" "${FTP_DIR:?}"

lftp_exec() {
	local fail_exit="$1"
	local cmds="$2"
	set +e
	lftp -u "${FTP_USER}","${FTP_PASS}" "${FTP_SERVER}" >"$lftp_log" 2>&1 <<EOF
set ssl:verify-certificate no
set ftp:ssl-force ${ssl_force}
set ftp:ssl-protect-data ${ssl_force}
set cmd:fail-exit ${fail_exit}
set net:max-retries 1
set net:timeout 30
set xfer:clobber on
cd "${FTP_DIR}"
${cmds}
bye
EOF
	local status=$?
	set -e
	return "$status"
}

write_stamp() {
	printf '%s %s\n' "$run_id" "$(date +%s)" >"$stamp_local"
}

# Download over any previous local copy. lftp refuses to replace a file
# unless clobber is on, and a failed verify used to rename the claim back.
fetch_to() {
	local remote="$1"
	local local_path="$2"
	rm -f "$local_path"
	lftp_exec yes "get ${remote} -o ${local_path}"
}

# 0 = usable stamp, 10 = stamp file is absent, 11 = present but unreadable, 2 = other failure.
read_remote_stamp() {
	if ! fetch_to ".deploy-lock/stamp" "$stamp_remote"; then
		if [[ -f "$lftp_log" ]] && grep -E -qi '^get:.*(no such file|not found)' "$lftp_log"; then
			return 10
		fi
		return 2
	fi
	local epoch
	epoch="$(stamp_epoch)"
	if [[ ! -s "$stamp_remote" || ! "$epoch" =~ ^[0-9]+$ ]]; then
		return 11
	fi
	return 0
}

stamp_epoch() {
	awk '{print $2}' "$stamp_remote"
}

stamp_is_stale() {
	local remote_epoch now
	remote_epoch="$(stamp_epoch)"
	now="$(date +%s)"
	[[ "$remote_epoch" =~ ^[0-9]+$ ]] && (( now - remote_epoch > stale_seconds ))
}

# Move the stamp aside. Only one runner's rename succeeds.
claim_stamp() {
	lftp_exec yes "mv .deploy-lock/stamp ${claim_name}"
}

restore_claim() {
	lftp_exec yes "mv ${claim_name} .deploy-lock/stamp" || true
}

drop_claim_and_dir() {
	lftp_exec no "$(printf 'rm %s\nrmdir .deploy-lock\n' "$claim_name")" || true
}

# Delete a lock only when its stamp is still the stale bytes we observed.
steal_matching_stamp() {
	local expected
	expected="$(cat "$stamp_remote")"
	if ! claim_stamp; then
		echo "Another run claimed the deploy lock; not stealing."
		return 0
	fi
	if ! fetch_to "$claim_name" "$stamp_remote"; then
		restore_claim
		return 0
	fi
	if [[ "$(cat "$stamp_remote")" != "$expected" ]] || ! stamp_is_stale; then
		echo "Deploy lock stamp changed; putting it back."
		restore_claim
		return 0
	fi
	echo "Removing a stale rehearsal deploy lock."
	drop_claim_and_dir
}

# Remove leftover claim files when stamp is absent. Do not rm stamp itself:
# a new run can create that name after this check, and rmdir fails while it exists.
# An unreadable stamp is renamed aside and deleted only if it is still unreadable.
steal_empty_lock() {
	set +e
	read_remote_stamp
	local status=$?
	set -e
	if [[ "$status" -eq 0 ]]; then
		echo "A usable deploy lock stamp appeared; leaving it."
		return 0
	fi
	if [[ "$status" -eq 11 ]]; then
		steal_unreadable_stamp
		return 0
	fi
	if [[ "$status" -ne 10 ]]; then
		echo "Could not confirm the deploy lock is empty; leaving it."
		return 0
	fi
	echo "Removing leftover deploy-lock claim files."
	lftp_exec no $'glob rm .deploy-lock/stamp.claim.*\nrmdir .deploy-lock' || true
}

steal_unreadable_stamp() {
	if ! claim_stamp; then
		echo "Another run claimed the deploy lock; not removing it."
		return 0
	fi
	if ! fetch_to "$claim_name" "$stamp_remote"; then
		restore_claim
		return 0
	fi
	local epoch
	epoch="$(stamp_epoch)"
	if [[ -s "$stamp_remote" && "$epoch" =~ ^[0-9]+$ ]]; then
		echo "Deploy lock stamp became usable; putting it back."
		restore_claim
		return 0
	fi
	echo "Removing an unreadable rehearsal deploy lock."
	drop_claim_and_dir
}

acquire() {
	local deadline=$((SECONDS + wait_seconds))
	local empty_since=""
	local read_status
	while true; do
		write_stamp
		if lftp_exec yes "$(printf 'mkdir .deploy-lock\nput %s -o .deploy-lock/stamp\n' "$stamp_local")"; then
			echo "Rehearsal deploy lock acquired."
			return 0
		fi
		set +e
		read_remote_stamp
		read_status=$?
		set -e
		if [[ "$read_status" -eq 0 ]]; then
			empty_since=""
			if stamp_is_stale; then
				steal_matching_stamp
				continue
			fi
		elif [[ "$read_status" -eq 10 || "$read_status" -eq 11 ]]; then
			if [[ -z "$empty_since" ]]; then
				empty_since=$SECONDS
			elif (( SECONDS - empty_since > empty_steal_seconds )); then
				steal_empty_lock
				empty_since=""
				continue
			fi
		else
			empty_since=""
		fi
		if (( SECONDS >= deadline )); then
			echo "Timed out waiting for the rehearsal deploy lock." >&2
			return 1
		fi
		sleep "$poll_seconds"
	done
}

release() {
	local expected_id
	if ! read_remote_stamp; then
		echo "No rehearsal deploy lock stamp to release."
		return 0
	fi
	expected_id="$(awk '{print $1}' "$stamp_remote")"
	if [[ "$expected_id" != "$run_id" ]]; then
		echo "Rehearsal deploy lock belongs to another run; leaving it."
		return 0
	fi
	if ! claim_stamp; then
		echo "Could not claim the deploy lock for release."
		return 0
	fi
	if ! fetch_to "$claim_name" "$stamp_remote"; then
		restore_claim
		return 0
	fi
	if [[ "$(awk '{print $1}' "$stamp_remote")" != "$run_id" ]]; then
		echo "Deploy lock stamp changed during release; putting it back."
		restore_claim
		return 0
	fi
	drop_claim_and_dir
	echo "Rehearsal deploy lock released."
}

case "$action" in
	acquire) acquire ;;
	release) release ;;
	*)
		echo "usage: rehearsal-deploy-lock.sh acquire|release|defaults" >&2
		exit 2
		;;
esac
