importScripts('https://www.gstatic.com/firebasejs/8.3.2/firebase-app.js');
importScripts('https://www.gstatic.com/firebasejs/8.3.2/firebase-messaging.js');

firebase.initializeApp({
    apiKey: "AIzaSyDGSw7CtaiaB3f41jed_IG_PpdUV0WJcnk",
    authDomain: "soutraly-vtc.firebaseapp.com",
    projectId: "soutraly-vtc",
    storageBucket: "soutraly-vtc.firebasestorage.app",
    messagingSenderId: "915395800328",
    appId: "1:915395800328:web:82cbe75430699467dc10bd",
    measurementId: ""
});

const messaging = firebase.messaging();
messaging.setBackgroundMessageHandler(function (payload) {
    return self.registration.showNotification(payload.data.title, {
        body: payload.data.body ? payload.data.body : '',
        icon: payload.data.icon ? payload.data.icon : ''
    });
});