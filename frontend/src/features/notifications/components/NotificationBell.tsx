import { useEffect, useRef, useState } from 'react';
import './bell.css';
import { formatDate } from '@/lib/format';
import { useMarkNotificationsRead, useNotifications } from '../api';

/** Cloche de l'en-tête : nombre de non-lues, liste déroulante, « marquer comme lu » (US-42). */
export function NotificationBell() {
  const [open, setOpen] = useState(false);
  const { data, isError } = useNotifications();
  const markRead = useMarkNotificationsRead();
  const panelRef = useRef<HTMLDivElement>(null);

  const notifications = data?.data ?? [];
  const unread = data?.unread_count ?? 0;
  const unreadIds = notifications.filter((n) => !n.read_at && n.id).map((n) => n.id as string);

  useEffect(() => {
    if (!open) return;
    const onKey = (event: KeyboardEvent) => {
      if (event.key === 'Escape') setOpen(false);
    };
    const onClick = (event: MouseEvent) => {
      if (panelRef.current && !panelRef.current.contains(event.target as Node)) setOpen(false);
    };
    document.addEventListener('keydown', onKey);
    document.addEventListener('mousedown', onClick);
    return () => {
      document.removeEventListener('keydown', onKey);
      document.removeEventListener('mousedown', onClick);
    };
  }, [open]);

  const label = unread > 0 ? `Notifications (${unread} non lue${unread > 1 ? 's' : ''})` : 'Notifications';

  return (
    <div className="notification-bell" ref={panelRef}>
      <button
        type="button"
        className="notification-bell__button"
        aria-label={label}
        aria-expanded={open}
        aria-haspopup="true"
        onClick={() => setOpen((value) => !value)}
      >
        <span aria-hidden="true">🔔</span>
        {unread > 0 && (
          <span className="notification-bell__badge" aria-hidden="true">
            {unread > 99 ? '99+' : unread}
          </span>
        )}
      </button>
      {open && (
        <div className="notification-bell__panel" role="region" aria-label="Liste des notifications">
          {isError && <p role="alert">Impossible de charger les notifications.</p>}
          {unreadIds.length > 0 && (
            <button type="button" disabled={markRead.isPending} onClick={() => markRead.mutate(unreadIds)}>
              Tout marquer comme lu
            </button>
          )}
          {notifications.length === 0 && !isError ? (
            <p>Aucune notification.</p>
          ) : (
            <ul>
              {notifications.map((notification) => (
                <li key={notification.id} className={notification.read_at ? undefined : 'notification-bell__unread'}>
                  <strong>{notification.title}</strong>
                  <p>{notification.body}</p>
                  <small>{formatDate(notification.created_at)}</small>
                  {!notification.read_at && notification.id && (
                    <button
                      type="button"
                      disabled={markRead.isPending}
                      onClick={() => markRead.mutate([notification.id as string])}
                      aria-label={`Marquer comme lu : ${notification.title ?? ''}`}
                    >
                      Marquer comme lu
                    </button>
                  )}
                </li>
              ))}
            </ul>
          )}
        </div>
      )}
    </div>
  );
}
