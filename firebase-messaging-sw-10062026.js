importScripts('https://www.gstatic.com/firebasejs/8.3.2/firebase-app.js');
importScripts('https://www.gstatic.com/firebasejs/8.3.2/firebase-messaging.js');

firebase.initializeApp({
    apiKey: "AIzaSyCO5Q6BfrmKly1xAQgxHs4b5ECHi9V9P2E",
    authDomain: "soutraly-vtc-v2.firebaseapp.com",
    projectId: "soutraly-vtc-v2",
    storageBucket: "soutraly-vtc-v2.appspot.com",
    messagingSenderId: "286227810784",
    appId: "1:286227810784:android:bb861d4adcc994fc04c385",
    measurementId: ""
});

const messaging = firebase.messaging();
messaging.setBackgroundMessageHandler(function (payload) {
    return self.registration.showNotification(payload.data.title, {
        body: payload.data.body ? payload.data.body : '',
        icon: payload.data.icon ? payload.data.icon : ''
    });
});