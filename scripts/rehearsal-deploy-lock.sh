#!/usr/bin/env bash
# Serialize rehearsal site deploys without GitHub's one-slot queue.
# GitHub cancels a pending run when a newer one arrives, even when
# cancel-in-progress is false. This lock lets every run stay in progress
# and wait. The stamp is this run's id, so release does not delete another
# run's lock. A stamp older than STALE_SECONDS, or a lock with no stamp for
# EMPTY_STEAL_SECONDS, is removed so a killed runner cannot block deploys.
set -euo pipefail

action="${1:?usage: rehearsal-deploy-lock.sh acquire|release}"
: "${FTP_SERVER:?}" "${FTP_USER:?}" "${FTP_PASS:?}" "${FTP_DIR:?}"

# Production deploys use FTPS. Tests can set REHEARSAL_FTP_SSL=no.
ssl_force="${REHEARSAL_FTP_SSL:-yes}"
run_id="${GITHUB_RUN_ID:-local-$$}"
wait_seconds="${WAIT_SECONDS:-1200}"
stale_seconds="${STALE_SECONDS:-1800}"
empty_steal_seconds="${EMPTY_STEAL_SECONDS:-120}"
poll_seconds="${LOCK_POLL_SECONDS:-15}"
stamp_local="${REHEARSAL_LOCK_STAMP:-/tmp/rehearsal-deploy-lock-stamp}"
stamp_remote="${REHEARSAL_LOCK_REMOTE:-/tmp/rehearsal-deploy-lock-remote}"

lftp_exec() {
	local fail_exit="$1"
	local cmds="$2"
	local log
	log="$(mktemp)"
	set +e
	lftp -u "${FTP_USER}","${FTP_PASS}" "${FTP_SERVER}" >"$log" 2>&1 <<EOF
set ssl:verify-certificate no
set ftp:ssl-force ${ssl_force}
set ftp:ssl-protect-data ${ssl_force}
set cmd:fail-exit ${fail_exit}
set net:max-retries 1
set net:timeout 30
cd "${FTP_DIR}"
${cmds}
bye
EOF
	local status=$?
	set -e
	rm -f "$log"
	return "$status"
}

write_stamp() {
	printf '%s %s\n' "$run_id" "$(date +%s)" >"$stamp_local"
}

read_remote_stamp() {
	rm -f "$stamp_remote"
	if ! lftp_exec yes "get .deploy-lock/stamp -o ${stamp_remote}"; then
		return 1
	fi
	[[ -s "$stamp_remote" ]]
}

steal_lock() {
	echo "Removing a stale rehearsal deploy lock."
	lftp_exec no $'rm .deploy-lock/stamp\nrmdir .deploy-lock' || true
}

acquire() {
	local deadline=$((SECONDS + wait_seconds))
	local empty_since=""
	while true; do
		write_stamp
		if lftp_exec yes "$(printf 'mkdir .deploy-lock\nput %s -o .deploy-lock/stamp\n' "$stamp_local")"; then
			echo "Rehearsal deploy lock acquired."
			return 0
		fi
		if read_remote_stamp; then
			empty_since=""
			local remote_epoch
			remote_epoch="$(awk '{print $2}' "$stamp_remote")"
			local now
			now="$(date +%s)"
			if [[ "$remote_epoch" =~ ^[0-9]+$ ]] && (( now - remote_epoch > stale_seconds )); then
				steal_lock
				continue
			fi
		else
			if [[ -z "$empty_since" ]]; then
				empty_since=$SECONDS
			elif (( SECONDS - empty_since > empty_steal_seconds )); then
				steal_lock
				empty_since=""
				continue
			fi
		fi
		if (( SECONDS >= deadline )); then
			echo "Timed out waiting for the rehearsal deploy lock." >&2
			return 1
		fi
		sleep "$poll_seconds"
	done
}

release() {
	if ! read_remote_stamp; then
		echo "No rehearsal deploy lock stamp to release."
		return 0
	fi
	local remote_id
	remote_id="$(awk '{print $1}' "$stamp_remote")"
	if [[ "$remote_id" != "$run_id" ]]; then
		echo "Rehearsal deploy lock belongs to another run; leaving it."
		return 0
	fi
	lftp_exec no $'rm .deploy-lock/stamp\nrmdir .deploy-lock' || true
	echo "Rehearsal deploy lock released."
}

case "$action" in
	acquire) acquire ;;
	release) release ;;
	*)
		echo "usage: rehearsal-deploy-lock.sh acquire|release" >&2
		exit 2
		;;
esac
