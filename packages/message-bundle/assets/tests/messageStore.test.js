import { describe, it, expect, vi, beforeEach } from 'vitest';
import { setActivePinia, createPinia } from 'pinia';
import { useMessageStore } from '../stores/messageStore';
import * as service from '../service/messageService';

vi.mock('../service/messageService', () => ({
  getUnreadCountService: vi.fn(),
  getInboxService: vi.fn(),
  getMessageService: vi.fn(),
  toggleReadMessageService: vi.fn(),
  markAllMessagesAsReadService: vi.fn(),
  toggleArchiveMessageService: vi.fn(),
  getSentMessagesService: vi.fn(),
  sendMessageService: vi.fn(),
}));

describe('useMessageStore', () => {
  let store;

  beforeEach(() => {
    setActivePinia(createPinia());
    store = useMessageStore();
    vi.clearAllMocks();
  });

  it('initializes with default state', () => {
    expect(store.messages).toEqual([]);
    expect(store.sentMessages).toEqual([]);
    expect(store.currentMessage).toBeNull();
    expect(store.unreadCount).toBe(0);
    expect(store.isLoading).toBe(false);
    expect(store.activeFilter).toBe('all');
    expect(store.hasUnread).toBe(false);
  });

  it('fetchUnreadCount updates unreadCount and hasUnread getter', async () => {
    service.getUnreadCountService.mockResolvedValueOnce({ unreadCount: 3 });

    const count = await store.fetchUnreadCount();

    expect(count).toBe(3);
    expect(store.unreadCount).toBe(3);
    expect(store.hasUnread).toBe(true);
  });

  it('fetchInbox sets messages and unreadCount', async () => {
    const fakeMessages = [
      { id: 1, sujet: 'Bienvenue', isLu: false, isArchive: false },
      { id: 2, sujet: 'Emploi du temps', isLu: true, isArchive: false },
    ];
    service.getInboxService.mockResolvedValueOnce({ messages: fakeMessages, unreadCount: 1 });

    await store.fetchInbox();

    expect(store.messages).toEqual(fakeMessages);
    expect(store.unreadCount).toBe(1);
    expect(store.isLoading).toBe(false);
  });

  it('fetchMessage reprend le décompte de non lus du serveur', async () => {
    store.unreadCount = 2;
    const msg = { id: 1, sujet: 'Message test', isLu: true, unreadCount: 2 };
    service.getMessageService.mockResolvedValueOnce(msg);

    const result = await store.fetchMessage(1);

    expect(result).toEqual(msg);
    expect(store.currentMessage).toEqual(msg);
    expect(store.unreadCount).toBe(2);
  });

  it('toggleRead updates state of message in list and currentMessage', async () => {
    store.messages = [
      { id: 1, sujet: 'Msg 1', isLu: false },
      { id: 2, sujet: 'Msg 2', isLu: false },
    ];
    store.currentMessage = { id: 1, sujet: 'Msg 1', isLu: false };
    service.toggleReadMessageService.mockResolvedValueOnce({ success: true, isLu: true, unreadCount: 0 });

    await store.toggleRead(1, true);

    expect(store.messages[0].isLu).toBe(true);
    expect(store.currentMessage.isLu).toBe(true);
    expect(store.unreadCount).toBe(0);
  });

  it('markAllAsRead sets all messages as read and resets unreadCount', async () => {
    store.messages = [
      { id: 1, isLu: false },
      { id: 2, isLu: false },
    ];
    store.unreadCount = 2;
    service.markAllMessagesAsReadService.mockResolvedValueOnce({ success: true });

    await store.markAllAsRead();

    expect(store.messages.every((m) => m.isLu)).toBe(true);
    expect(store.unreadCount).toBe(0);
  });

  it('toggleArchive removes message from messages list when filter is inbox', async () => {
    store.activeFilter = 'all';
    store.messages = [
      { id: 1, isArchive: false },
      { id: 2, isArchive: false },
    ];
    service.toggleArchiveMessageService.mockResolvedValueOnce({ success: true, isArchive: true });

    await store.toggleArchive(1, true);

    expect(store.messages).toHaveLength(1);
    expect(store.messages[0].id).toBe(2);
  });

  it('fetchSentMessages populates sentMessages', async () => {
    const sentList = [{ id: 10, sujet: 'Annonce importante' }];
    service.getSentMessagesService.mockResolvedValueOnce({ messages: sentList });

    await store.fetchSentMessages();

    expect(store.sentMessages).toEqual(sentList);
  });

  it('fetchInbox demande la page courante et revient en arrière si elle est vide', async () => {
    store.first = 20;
    service.getInboxService
      .mockResolvedValueOnce({ messages: [], total: 20 })
      .mockResolvedValueOnce({ messages: [{ id: 1 }], total: 20 });

    await store.fetchInbox();

    expect(service.getInboxService).toHaveBeenLastCalledWith(expect.objectContaining({ limit: 20, offset: 0 }));
    expect(store.messages).toHaveLength(1);
    expect(store.total).toBe(20);
  });

  it('sendMessage calls messageService and returns response data', async () => {
    const payload = { sujet: 'Test envoi' };
    service.sendMessageService.mockResolvedValueOnce({ success: true, id: 99 });

    const res = await store.sendMessage(payload);

    expect(res).toEqual({ success: true, id: 99 });
  });
});

