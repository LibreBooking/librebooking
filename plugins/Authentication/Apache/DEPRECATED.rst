Apache authentication plugin: deprecated
========================================

The Apache authentication plugin is deprecated and will be removed in a
future release. The supported ways to sign in are the LDAP, ActiveDirectory,
SAML and Shibboleth plugins and the OAuth2 login.

What the plugin does
--------------------

It signs users in with the name the web server puts in ``REMOTE_USER``, with
almost no checks of its own.

What to use instead
-------------------

Use the LDAP or ActiveDirectory plugin, or put an identity provider such as
Keycloak in front (it can do Kerberos single sign-on) and connect it with
SAML or OAuth2.

See the authentication chapters of the documentation:
https://librebooking.readthedocs.io/

While the plugin is still shipped, LibreBooking writes an error to the log
on each request that loads it.

If you depend on this plugin and none of the alternatives works for you,
please open an issue at https://github.com/LibreBooking/librebooking/issues
and describe your setup.
