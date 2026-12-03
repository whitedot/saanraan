(function () {
    'use strict';

    var form = document.querySelector('[data-notification-web-push-key]');
    if (!form) {
        return;
    }

    var message = form.querySelector('[data-notification-web-push-message]');
    var submitButton = form.querySelector('button[type="submit"]');

    function showMessage(text) {
        message.textContent = text;
        message.hidden = false;
    }

    if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
        submitButton.disabled = true;
        showMessage('이 브라우저에서는 웹 푸시를 사용할 수 없습니다. 아이폰과 아이패드는 홈 화면에 추가한 뒤 그 앱에서 다시 열어 주세요.');
        return;
    }

    function applicationServerKey() {
        var value = form.getAttribute('data-notification-web-push-key').replace(/-/g, '+').replace(/_/g, '/');
        var binary = window.atob(value + '='.repeat((4 - value.length % 4) % 4));
        return Uint8Array.from(binary, function (character) {
            return character.charCodeAt(0);
        });
    }

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        message.hidden = true;
        submitButton.disabled = true;

        Notification.requestPermission().then(function (permission) {
            if (permission !== 'granted') {
                throw new Error('permission');
            }
            return navigator.serviceWorker.ready;
        }).then(function (registration) {
            // 같은 브라우저를 쓰던 다른 회원의 알림이 이 기기로 오지 않도록 기존 구독을 끊고 새로 만든다.
            return registration.pushManager.getSubscription().then(function (subscription) {
                return subscription ? subscription.unsubscribe() : true;
            }).then(function () {
                return registration.pushManager.subscribe({
                    userVisibleOnly: true,
                    applicationServerKey: applicationServerKey()
                });
            });
        }).then(function (subscription) {
            form.elements.endpoint.value = JSON.stringify(subscription);
            form.submit();
        }).catch(function (error) {
            submitButton.disabled = false;
            showMessage(error.message === 'permission'
                ? '알림 권한이 꺼져 있습니다. 브라우저 설정에서 이 사이트의 알림을 허용한 뒤 다시 시도하세요.'
                : '이 기기를 연결하지 못했습니다. 잠시 후 다시 시도하세요.');
        });
    });
})();
